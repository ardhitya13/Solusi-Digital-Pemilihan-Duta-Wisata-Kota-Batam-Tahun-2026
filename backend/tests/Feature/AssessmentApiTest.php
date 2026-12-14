<?php

namespace Tests\Feature;

use App\Models\CompetitionEdition;
use App\Models\ParticipantRegistration;
use App\Models\User;
use App\Services\Assessment\AssessmentRules;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentApiTest extends TestCase
{
    use RefreshDatabase;

    private function token(string $role): string
    {
        $actor = User::factory()->create(['role' => $role, 'account_status' => 'active']);

        return JWT::encode(['sub' => $actor->id, 'exp' => time() + 600], config('app.key'), 'HS256');
    }

    public function test_new_edition_is_empty_direct_draft_and_legacy_stays_read_only(): void
    {
        $this->withToken($this->token('admin'));
        $id = $this->postJson('/api/super-admin/competition-editions', ['year' => 2027])->assertCreated()->json('data.id');
        $config = $this->getJson('/api/super-admin/assessment/editions/'.$id)->assertOk()->assertJsonPath('data.formula_version', 'direct_v1')->json('data');
        $this->assertFalse($config['weights_saved']);
        $this->assertCount(4, $config['stages']);
        foreach ($config['stages'] as $stage) {
            $this->assertNull($stage['stage_weight']);
            $this->assertSame([], $stage['criteria']);
            $this->assertSame([], $stage['assignments']);
            $this->assertFalse($stage['can_submit']);
        }
        $legacy = CompetitionEdition::where('year', 2026)->firstOrFail();
        $this->getJson('/api/super-admin/assessment/editions/'.$legacy->id)->assertOk()->assertJsonPath('data.formula_version', 'legacy')->assertJsonPath('data.can_edit_weights', false);
        $this->putJson('/api/super-admin/assessment/editions/'.$legacy->id.'/weights', ['version' => 0])->assertStatus(409);
    }

    public function test_api_roles_missing_resource_invalid_total_and_stale_version(): void
    {
        $legacy = CompetitionEdition::where('year', 2026)->firstOrFail();
        $url = '/api/super-admin/assessment/editions/'.$legacy->id;
        $this->getJson($url)->assertUnauthorized();
        $this->withToken($this->token('participant'))->getJson($url)->assertForbidden();
        $this->withToken($this->token('judge'))->getJson($url)->assertForbidden();
        $this->withToken($this->token('admin'))->getJson('/api/super-admin/assessment/editions/999999')->assertNotFound();
        $id = $this->postJson('/api/super-admin/competition-editions', ['year' => 2027])->assertCreated()->json('data.id');
        $url = '/api/super-admin/assessment/editions/'.$id;
        $payload = ['version' => 0, 'stages' => array_map(fn ($stage) => ['stage' => $stage, 'assessment_mode' => 'numeric', 'stage_weight' => '25.00'], AssessmentRules::STAGES)];
        $invalid = $payload;
        $invalid['stages'][0]['stage_weight'] = '24.99';
        $this->putJson($url.'/weights', $invalid)->assertUnprocessable()->assertJsonValidationErrors('stages');
        $this->assertDatabaseCount('assessment_config_audits', 0);
        $this->putJson($url.'/weights', $payload)->assertOk()->assertJsonPath('data.version', 1);
        $this->putJson($url.'/weights', $payload)->assertStatus(409);
        $this->assertDatabaseCount('assessment_config_audits', 1);
        $this->withToken($this->token('judge'))->getJson('/api/judge/assessment/editions/'.$id)->assertOk()->assertJsonPath('data.stages', []);
    }

    public function test_stage_configuration_lists_only_eligible_participants_of_its_edition(): void
    {
        $this->withToken($this->token('admin'));
        $editionId = $this->postJson('/api/super-admin/competition-editions', ['year' => 2027])->assertCreated()->json('data.id');
        $eligible = User::factory()->create(['role' => 'participant']);
        $rejected = User::factory()->create(['role' => 'participant']);
        ParticipantRegistration::create(['edition_id' => $editionId, 'user_id' => $eligible->id, 'status' => 'submitted', 'selection_status' => 'Verified']);
        ParticipantRegistration::create(['edition_id' => $editionId, 'user_id' => $rejected->id, 'status' => 'submitted', 'selection_status' => 'Rejected']);
        $stages = $this->getJson('/api/super-admin/assessment/editions/'.$editionId)->assertOk()->json('data.stages');
        $this->assertSame(['P_API_'.$eligible->id], $stages[0]['eligible_participant_ids']);
        $this->assertSame([], $stages[2]['eligible_participant_ids']);
    }
}
