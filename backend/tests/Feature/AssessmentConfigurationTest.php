<?php

namespace Tests\Feature;

use App\Models\AssessmentStage;
use App\Models\CompetitionEdition;
use App\Models\ParticipantRegistration;
use App\Models\User;
use App\Services\Assessment\AssessmentAccess;
use App\Services\Assessment\AssessmentConfiguration;
use App\Services\Assessment\AssessmentHistory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AssessmentConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function setupDraft(): array
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-01 00:00:00', 'UTC'));
        $actor = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);
        $edition = CompetitionEdition::create(['year' => 2027, 'name' => 'Fixture 2027', 'status' => 'draft']);
        $edition->forceFill(['assessment_formula' => 'direct_v1'])->save();
        $service = app(AssessmentConfiguration::class);
        $service->initialize($edition);
        $service->weights($edition->id, $actor, ['version' => 0, 'stages' => [
            ['stage' => 'Audition', 'assessment_mode' => 'numeric', 'stage_weight' => 0], ['stage' => 'Pre Camp', 'assessment_mode' => 'notes', 'stage_weight' => null],
            ['stage' => 'Camp', 'assessment_mode' => 'numeric', 'stage_weight' => 30], ['stage' => 'Grand Final', 'assessment_mode' => 'numeric', 'stage_weight' => 70],
        ]]);

        return [$service, $edition, $actor, AssessmentStage::where('edition_id', $edition->id)->where('stage', 'Audition')->firstOrFail()];
    }

    public function test_criteria_are_atomic_and_case_insensitive_unique(): void
    {
        [$service,$edition,$actor,$stage] = $this->setupDraft();
        $service->criteria($edition->id, 'Audition', $actor, ['version' => $stage->config_version, 'criteria' => [['criterion_name' => 'Komunikasi', 'criterion_weight' => 100]]]);
        $old = $stage->criteria()->firstOrFail()->toArray();
        try {
            $service->criteria($edition->id, 'Audition', $actor, ['version' => $stage->fresh()->config_version, 'criteria' => [
                ['criterion_name' => 'Nama', 'criterion_weight' => 50], ['criterion_name' => ' nama ', 'criterion_weight' => 50],
            ]]);
            $this->fail('Duplicate name accepted');
        } catch (ValidationException) {
            $this->assertSame($old, $stage->criteria()->firstOrFail()->toArray());
        }
        $this->assertDatabaseCount('assessment_criteria', 1);
    }

    public function test_schedule_requires_ready_roster_and_mentor_cannot_be_official(): void
    {
        [$service,$edition,$actor,$stage] = $this->setupDraft();
        try {
            $service->schedule($edition->id, 'Audition', $actor, ['version' => $stage->config_version, 'start_at' => '2027-01-02T07:00:00+07:00', 'end_at' => '2027-01-02T08:00:00+07:00']);
            $this->fail('Invalid schedule accepted');
        } catch (ValidationException) {
            $this->assertNull($stage->fresh()->start_at);
        }
        $mentor = User::factory()->create(['role' => 'judge', 'judge_type' => 'mentor', 'account_status' => 'active']);
        $this->expectException(ValidationException::class);
        $service->assignments($edition->id, 'Audition', $actor, ['version' => $stage->config_version, 'assignments' => [['judge_user_id' => $mentor->id, 'permission' => 'official']]]);
    }

    public function test_committee_needs_explicit_assignment_and_schedule_wib_is_stored_utc(): void
    {
        [$service,$edition,$actor,$stage] = $this->setupDraft();
        $judge = User::factory()->create(['role' => 'judge', 'judge_type' => 'committee', 'account_status' => 'active']);
        $service->criteria($edition->id, 'Audition', $actor, ['version' => $stage->config_version, 'criteria' => [['criterion_name' => 'Kriteria', 'criterion_weight' => 100]]]);
        $service->assignments($edition->id, 'Audition', $actor, ['version' => $stage->fresh()->config_version, 'assignments' => [['judge_user_id' => $judge->id, 'permission' => 'official']]]);
        $service->schedule($edition->id, 'Audition', $actor, ['version' => $stage->fresh()->config_version, 'start_at' => '2027-01-02T07:00:00+07:00', 'end_at' => '2027-01-02T08:00:00+07:00']);
        $this->assertSame('2027-01-02 00:00:00', $stage->fresh()->start_at->format('Y-m-d H:i:s'));
        $this->assertSame($judge->id, (new AssessmentAccess)->official($actor, $stage->fresh(), $judge->id)->id);
        $this->assertDatabaseHas('assessment_config_audits', ['edition_id' => $edition->id, 'action' => 'schedule', 'actor_user_id' => $actor->id]);
    }

    public function test_edition_scope_and_elimination_are_checked_in_backend(): void
    {
        [$service,$edition,$actor,$stage] = $this->setupDraft();
        $participant = User::factory()->create(['role' => 'participant']);
        $registration = ParticipantRegistration::create(['edition_id' => $edition->id, 'user_id' => $participant->id, 'selection_status' => 'Rejected']);
        try {
            (new AssessmentAccess)->participant($edition, 'P_API_'.$participant->id, 'Audition');
            $this->fail('Eliminated participant accepted');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertTrue((new AssessmentHistory)->editionHasHistory($edition->id));
        $this->assertTrue((new AssessmentHistory)->userHasHistoryOrAssignment($participant->id));
        $legacy = CompetitionEdition::where('year', 2026)->firstOrFail();
        $this->expectException(HttpException::class);
        (new AssessmentAccess)->participant($legacy,'P_API_'.$participant->id,'Audition');
    }
}
