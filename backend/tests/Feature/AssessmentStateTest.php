<?php

namespace Tests\Feature;

use App\Models\AssessmentStage;
use App\Models\CompetitionEdition;
use App\Models\User;
use App\Services\Assessment\AssessmentState;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AssessmentStateTest extends TestCase
{
    use RefreshDatabase;

    private function configured(): array
    {
        $edition = CompetitionEdition::create(['year' => 2027, 'name' => 'Fixture 2027', 'status' => 'ongoing', 'is_active' => true]);
        $edition->forceFill(['assessment_formula' => 'direct_v1', 'assessment_weights_saved_at' => now()])->save();
        $stage = AssessmentStage::create(['edition_id' => $edition->id, 'stage' => 'Audition', 'assessment_mode' => 'numeric', 'stage_weight' => 100, 'start_at' => '2027-01-02 00:00:00', 'end_at' => '2027-01-02 01:00:00', 'criteria_saved_at' => now()]);
        $stage->criteria()->create(['criterion_key' => 'fixture-a', 'criterion_name' => 'Kriteria Fixture', 'criterion_weight' => 100, 'sort_order' => 0]);
        $judge = User::factory()->create(['role' => 'judge']);
        $stage->assignments()->create(['judge_user_id' => $judge->id, 'permission' => 'official', 'judge_type_snapshot' => 'judge']);

        return [$edition, $stage];
    }

    public function test_start_inclusive_end_exclusive_and_future_stage_stays_editable(): void
    {
        [$edition,$stage] = $this->configured();
        $future = AssessmentStage::create(['edition_id' => $edition->id, 'stage' => 'Camp', 'assessment_mode' => 'numeric', 'start_at' => '2027-01-03 00:00:00']);
        $state = new AssessmentState;
        $this->travelTo(CarbonImmutable::parse('2027-01-01 23:59:59', 'UTC'));
        $state->synchronize($edition->id);
        $this->assertNull($stage->fresh()->locked_at);
        $this->assertFalse($state->status($edition, $stage)['can_submit']);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 00:00:00', 'UTC'));
        $state->synchronize($edition->id);
        $this->assertNotNull($stage->fresh()->locked_at);
        $this->assertNotNull($edition->fresh()->assessment_locked_at);
        $this->assertTrue($state->status($edition->fresh(), $stage->fresh())['can_submit']);
        $this->assertTrue($state->status($edition->fresh(), $future->fresh())['can_edit']);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 01:00:00', 'UTC'));
        $this->assertFalse($state->status($edition->fresh(), $stage->fresh())['can_submit']);
    }

    public function test_lock_persists_after_reschedule_and_archive_reactivation(): void
    {
        [$edition,$stage] = $this->configured();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 00:00:00', 'UTC'));
        $state = new AssessmentState;
        $state->synchronize($edition->id);
        // Simulate an out-of-band schedule update; it must not clear persisted locks.
        $stage->update(['start_at' => '2027-02-01 00:00:00', 'end_at' => '2027-02-01 01:00:00']);
        $edition->update(['status' => 'archived']);
        $this->assertFalse($state->status($edition->fresh(), $stage->fresh())['can_edit']);
        $edition->update(['status' => 'ongoing']);
        $state->synchronize($edition->id);
        $this->assertFalse($state->status($edition->fresh(), $stage->fresh())['can_edit']);
        $this->assertNotNull($edition->fresh()->assessment_locked_at);
    }

    public function test_rejected_edit_commits_time_lock_and_stale_version_is_conflict(): void
    {
        [$edition,$stage] = $this->configured();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 00:00:00', 'UTC'));
        $state = new AssessmentState;
        try {
            $state->mutate($edition->id, function ($lockedEdition, $stages) use ($state): void {
                $state->assertStageEditable($lockedEdition, $stages->first());
            });
            $this->fail('Locked edit should fail.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertNotNull($stage->fresh()->locked_at);
        $this->expectException(HttpException::class);
        $state->assertVersion(2, 1);
    }

    public function test_existing_edition_defaults_to_legacy_without_configuration_rows(): void
    {
        $legacy = CompetitionEdition::where('year', 2026)->firstOrFail();
        $this->assertSame('legacy', $legacy->assessment_formula);
        $this->assertDatabaseCount('assessment_stages', 0);
        $this->expectException(HttpException::class);
        (new AssessmentState)->assertDirectEditable($legacy);
    }
}
