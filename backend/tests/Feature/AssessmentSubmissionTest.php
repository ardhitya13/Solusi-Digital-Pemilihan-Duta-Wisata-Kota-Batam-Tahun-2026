<?php

namespace Tests\Feature;

use App\Models\AssessmentStage;
use App\Models\CompetitionEdition;
use App\Models\JudgeScoreDetail;
use App\Models\JudgeNote;
use App\Models\ParticipantRegistration;
use App\Models\User;
use App\Services\Assessment\AssessmentRecap;
use App\Services\Assessment\AssessmentState;
use App\Services\Assessment\AssessmentSubmission;
use App\Services\Assessment\AssessmentTop20;
use App\Services\Assessment\AssessmentWinners;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        CompetitionEdition::query()->update(['is_active' => false]);
        $edition = CompetitionEdition::create(['year' => 2027, 'name' => 'Fixture', 'is_active' => true, 'status' => 'ongoing']);
        $edition->forceFill(['assessment_formula' => 'direct_v1', 'assessment_weights_saved_at' => now()])->save();
        $stage = AssessmentStage::create(['edition_id' => $edition->id, 'stage' => 'Audition', 'assessment_mode' => 'numeric', 'stage_weight' => 100, 'criteria_saved_at' => now(), 'start_at' => now()->subMinute(), 'end_at' => now()->addHour()]);
        foreach ([20, 25, 20, 15, 20] as $i => $weight) {
            $stage->criteria()->create(['criterion_key' => 'c_'.$i, 'criterion_name' => 'Fixture '.$i, 'criterion_weight' => $weight, 'sort_order' => $i]);
        }
        $judge = User::factory()->create(['role' => 'judge', 'account_status' => 'active']);
        $stage->assignments()->create(['judge_user_id' => $judge->id, 'permission' => 'official', 'judge_type_snapshot' => 'judge']);
        $participant = User::factory()->create(['role' => 'participant']);
        ParticipantRegistration::create(['edition_id' => $edition->id, 'user_id' => $participant->id, 'status' => 'submitted', 'gender' => 'Encik', 'selection_status' => 'Verified']);
        app(AssessmentState::class)->synchronize($edition->id);
        $payload = ['edition_id' => $edition->id, 'stage' => 'Audition', 'participant_id' => 'P_API_'.$participant->id, 'config_version' => $stage->fresh()->config_version, 'score' => ['c_0' => '18', 'c_1' => '23', 'c_2' => '17', 'c_3' => '13', 'c_4' => '19'], 'total_score' => 999];

        return [$edition, $stage, $judge, $payload];
    }

    private function authenticate(User $user): void
    {
        $this->withToken(JWT::encode(['sub' => $user->id, 'exp' => time() + 600], config('app.key'), 'HS256'));
    }

    public function test_http_direct_score_snapshot_replay_and_audited_correction_after_end(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        $admin = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);
        $this->authenticate($admin);
        $payload['judge_user_id'] = $judge->id;
        $result = $this->postJson('/api/judge/scores', $payload)->assertCreated()->assertJsonPath('data.total_score', 90)->json('data');
        $this->assertDatabaseHas('judge_scores', ['id' => $result['id'], 'submitted_by_user_id' => $admin->id, 'judge_user_id' => $judge->id, 'formula_version' => 'direct_v1']);
        $this->assertDatabaseHas('judge_score_details', ['judge_score_id' => $result['id'], 'criterion_name_snapshot' => 'Fixture 0', 'criterion_value' => 18, 'weighted_value' => 18]);
        $this->postJson('/api/judge/scores', $payload)->assertStatus(409);
        $this->assertDatabaseCount('judge_scores', 1);
        $this->travel(2)->hours();
        $correction = ['edition_id' => $edition->id, 'score' => $payload['score'], 'revision_version' => 0];
        $url = '/api/super-admin/scoring/scores/'.$result['id'].'/correct';
        $this->patchJson($url, $correction)->assertUnprocessable();
        $correction['reason'] = 'Koreksi fixture';
        $correction['score']['c_0'] = '0';
        $this->patchJson($url, $correction)->assertOk()->assertJsonPath('data.total_score', 72)->assertJsonPath('data.revision_version', 1);
        $this->patchJson($url, $correction)->assertStatus(409);
        $this->assertDatabaseHas('judge_score_revisions', ['old_total_score' => 90, 'new_total_score' => 72, 'actor_user_id' => $admin->id]);
        $this->assertDatabaseHas('participant_registrations', ['edition_id' => $edition->id, 'selection_status' => 'Verified']);
    }

    public function test_detail_failure_rolls_back_parent_and_revision(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        $service = app(AssessmentSubmission::class);
        JudgeScoreDetail::creating(function (): void {
            throw new \RuntimeException('Synthetic detail failure');
        });
        try {
            $service->submit($edition->id, $judge, $payload);
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic detail failure', $exception->getMessage());
        } finally {
            JudgeScoreDetail::flushEventListeners();
        }
        $this->assertDatabaseCount('judge_scores', 0);
        $record = $service->submit($edition->id, $judge, $payload);
        $admin = User::factory()->create(['role' => 'admin']);
        JudgeScoreDetail::creating(function (): void {
            throw new \RuntimeException('Synthetic correction failure');
        });
        try {
            $service->correct($record, $admin, ['edition_id' => $edition->id, 'score' => array_fill_keys(array_keys($payload['score']), 0), 'reason' => 'Fixture rollback', 'revision_version' => 0]);
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic correction failure', $exception->getMessage());
        } finally {
            JudgeScoreDetail::flushEventListeners();
        }
        $this->assertSame('90.00', $record->fresh()->total_score);
        $this->assertDatabaseCount('judge_score_details', 5);
        $this->assertDatabaseCount('judge_score_revisions', 0);
    }

    public function test_raw_json_duplicate_exponent_and_overprecision_are_rejected(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        $this->authenticate($judge);
        $rawToken = JWT::encode(['sub' => $judge->id, 'exp' => time() + 600], config('app.key'), 'HS256');
        $base = '{"edition_id":'.$edition->id.',"stage":"Audition","participant_id":"'.$payload['participant_id'].'","config_version":'.$payload['config_version'].',"score":';
        foreach ([
            '{"c_0":18,"c_0":19,"c_1":23,"c_2":17,"c_3":13,"c_4":19}',
            '{"c_0":18.000,"c_1":23,"c_2":17,"c_3":13,"c_4":19}',
            '{"c_0":1e1,"c_1":23,"c_2":17,"c_3":13,"c_4":19}',
        ] as $scores) {
            $this->call('POST', '/api/judge/scores', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$rawToken, 'HTTP_ACCEPT' => 'application/json'], $base.$scores.'}')->assertUnprocessable();
        }
        $this->assertDatabaseCount('judge_scores', 0);
    }

    public function test_notes_follow_assignment_and_window_even_after_score(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        $mentor = User::factory()->create(['role' => 'judge', 'judge_type' => 'mentor', 'account_status' => 'active']);
        $stage->assignments()->create(['judge_user_id' => $mentor->id, 'permission' => 'notes', 'judge_type_snapshot' => 'mentor']);
        $this->authenticate($mentor);
        $note = ['edition_id' => $edition->id, 'participant_id' => $payload['participant_id'], 'stage' => 'Audition', 'content' => 'Catatan sintetis', 'config_version' => $payload['config_version']];
        $this->postJson('/api/judge/scores', $payload)->assertForbidden();
        $this->postJson('/api/judge/notes', $note)->assertCreated();
        $this->authenticate($judge);
        $this->postJson('/api/judge/scores', $payload)->assertCreated();
        $this->postJson('/api/judge/notes', $note)->assertCreated();
        $this->travel(2)->hours();
        $this->postJson('/api/judge/notes', $note)->assertStatus(409);
        $this->assertDatabaseCount('judge_notes', 2);
    }

    public function test_recap_requires_full_roster_and_accepts_zero_audition(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        $second = User::factory()->create(['role' => 'judge', 'account_status' => 'active']);
        $stage->assignments()->create(['judge_user_id' => $second->id, 'permission' => 'official', 'judge_type_snapshot' => 'judge']);
        $payload['score'] = array_fill_keys(array_keys($payload['score']), '0');
        $this->authenticate($judge);
        $this->postJson('/api/judge/scores', $payload)->assertCreated()->assertJsonPath('data.total_score', 0);
        $recap = app(AssessmentRecap::class)->build($edition);
        $this->assertSame(2, $recap['data'][0]['stages']['Audition']['required']);
        $this->assertSame(1, $recap['data'][0]['stages']['Audition']['submitted']);
        $this->assertFalse($recap['data'][0]['stages']['Audition']['complete']);
        $this->assertNull($recap['data'][0]['audition_average']);
        $this->assertFalse(app(AssessmentTop20::class)->preview($edition)['ready']);
        $admin = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);
        $this->authenticate($admin);
        $this->postJson('/api/super-admin/scoring/audition/top20-apply')->assertStatus(409);
        $this->assertDatabaseHas('participant_registrations', ['edition_id' => $edition->id, 'selection_status' => 'Verified']);
        $this->authenticate($second);
        $this->postJson('/api/judge/scores', $payload)->assertCreated();
        $recap = app(AssessmentRecap::class)->build($edition);
        $this->assertTrue($recap['data'][0]['stages']['Audition']['complete']);
        $this->assertSame('0.00', $recap['data'][0]['audition_average']);
        $this->authenticate($admin);
        $this->postJson('/api/super-admin/scoring/audition/top20-apply')->assertOk()->assertJsonPath('data.promoted_total', 1);
        $this->assertDatabaseHas('participant_registrations', ['edition_id' => $edition->id, 'selection_status' => 'PreCamp']);
    }

    public function test_winner_preview_blocks_incomplete_final_and_recap_exposes_dynamic_headers(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        ParticipantRegistration::where('edition_id', $edition->id)->update(['selection_status' => 'GrandFinal']);
        $admin = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);
        $this->authenticate($admin);
        $recap = $this->getJson('/api/judge/scores/recap?edition_id='.$edition->id)->assertOk();
        $recap->assertJsonPath('meta.formula_version', 'direct_v1')
            ->assertJsonPath('meta.criteria.Audition.0.criterion_name', 'Fixture 0')
            ->assertJsonPath('data.0.final_complete', false);
        $preview = $this->getJson('/api/super-admin/assessment/editions/'.$edition->id.'/winners-preview')->assertOk();
        $preview->assertJsonPath('data.ready', false);
        $this->assertCount(1, $preview->json('data.incomplete'));
    }

    public function test_notes_only_stage_recap_exposes_notes_without_numeric_result(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        $notesStage = AssessmentStage::create(['edition_id' => $edition->id, 'stage' => 'Pre Camp', 'assessment_mode' => 'notes', 'stage_weight' => 0]);
        $notesStage->assignments()->create(['judge_user_id' => $judge->id, 'permission' => 'notes', 'judge_type_snapshot' => 'judge']);
        JudgeNote::create(['edition_id' => $edition->id, 'participant_id' => $payload['participant_id'],
            'author_user_id' => $judge->id, 'stage' => 'Pre Camp', 'author_role' => 'judge', 'content' => 'Catatan sintetis saja', 'created_at_note' => now()]);
        $result = app(AssessmentRecap::class)->build($edition)['data'][0]['stages']['Pre Camp'];
        $this->assertSame('notes', $result['mode']);
        $this->assertNull($result['average']);
        $this->assertSame('Catatan sintetis saja', $result['notes'][0]['content']);
    }

    public function test_equal_final_scores_require_manual_winner_decision(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        ParticipantRegistration::where('edition_id', $edition->id)->update(['selection_status' => 'GrandFinal']);
        $other = User::factory()->create(['role' => 'participant']);
        ParticipantRegistration::create(['edition_id' => $edition->id, 'user_id' => $other->id, 'status' => 'submitted', 'gender' => 'Encik', 'selection_status' => 'GrandFinal']);
        $originalParticipantId = $payload['participant_id'];
        $payload['score'] = array_fill_keys(array_keys($payload['score']), '0');
        app(AssessmentSubmission::class)->submit($edition->id, $judge, $payload);
        $payload['participant_id'] = 'P_API_'.$other->id;
        app(AssessmentSubmission::class)->submit($edition->id, $judge, $payload);
        $preview = app(AssessmentWinners::class)->preview($edition);
        $this->assertFalse($preview['ready']);
        $this->assertSame([], $preview['incomplete']);
        $this->assertSame('0.00', $preview['ties_at_winner_slots']['Encik'][0]['score']);

        $admin = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);
        $this->authenticate($admin);
        $manual = $this->patchJson('/api/super-admin/vote/jury', [
            'auto_from_recap' => false,
            'judge_encik_winners' => [
                ['rank' => 1, 'participantId' => 'P_API_'.$other->id, 'totalScore' => 0],
                ['rank' => 2, 'participantId' => $originalParticipantId, 'totalScore' => 0],
            ],
        ])->assertOk();
        $manual->assertJsonPath('data.judge_encik_winners.0.participantId', 'P_API_'.$other->id)
            ->assertJsonPath('data.judge_encik_published', false);
    }

    public function test_complete_direct_final_preview_and_auto_winner_save_use_server_recap(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        ParticipantRegistration::where('edition_id', $edition->id)->update(['selection_status' => 'GrandFinal']);
        app(AssessmentSubmission::class)->submit($edition->id, $judge, $payload);
        $puan = User::factory()->create(['role' => 'participant']);
        ParticipantRegistration::create(['edition_id' => $edition->id, 'user_id' => $puan->id,
            'status' => 'submitted', 'gender' => 'Puan', 'selection_status' => 'GrandFinal']);
        $payload['participant_id'] = 'P_API_'.$puan->id;
        $payload['score'] = array_fill_keys(array_keys($payload['score']), '0');
        app(AssessmentSubmission::class)->submit($edition->id, $judge, $payload);

        $admin = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);
        $this->authenticate($admin);
        $preview = $this->getJson('/api/super-admin/assessment/editions/'.$edition->id.'/winners-preview')->assertOk();
        $preview->assertJsonPath('data.ready', true)
            ->assertJsonPath('data.ranking_encik.0.final_score', '90.00')
            ->assertJsonPath('data.ranking_puan.0.final_score', '0.00');
        $this->patchJson('/api/super-admin/vote/jury', [
            'auto_from_recap' => true,
            'judge_encik_winners' => [['rank' => 1, 'participantId' => $preview->json('data.ranking_encik.0.participant_id'), 'totalScore' => 90]],
            'judge_puan_winners' => [['rank' => 1, 'participantId' => $preview->json('data.ranking_puan.0.participant_id'), 'totalScore' => 0]],
        ])->assertOk()->assertJsonPath('data.judge_encik_published', false)
            ->assertJsonPath('data.judge_puan_published', false);
    }

    public function test_equal_scores_at_tenth_audition_slot_block_auto_top20(): void
    {
        [$edition, $stage, $judge, $payload] = $this->fixture();
        $payload['score'] = array_fill_keys(array_keys($payload['score']), '0');
        app(AssessmentSubmission::class)->submit($edition->id, $judge, $payload);
        for ($index = 0; $index < 10; $index++) {
            $other = User::factory()->create(['role' => 'participant']);
            ParticipantRegistration::create(['edition_id' => $edition->id, 'user_id' => $other->id, 'status' => 'submitted', 'gender' => 'Encik', 'selection_status' => 'Verified']);
            $payload['participant_id'] = 'P_API_'.$other->id;
            app(AssessmentSubmission::class)->submit($edition->id, $judge, $payload);
        }
        $preview = app(AssessmentTop20::class)->preview($edition);
        $this->assertFalse($preview['ready']);
        $this->assertSame([], $preview['missing']);
        $this->assertSame('0.00', $preview['ties_at_quota']['Encik']);
        $this->assertCount(10, $preview['top_encik']);
    }
}
