<?php

namespace Tests\Feature;

use App\Models\CompetitionEdition;
use App\Models\JudgeScore;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        $admin = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);

        return JWT::encode(['sub' => $admin->id, 'exp' => time() + 600], config('app.key'), 'HS256');
    }

    public function test_http_delete_cannot_cascade_legacy_scores_and_cannot_delete_judge(): void
    {
        $token = $this->adminToken();
        $edition = CompetitionEdition::where('year', 2026)->firstOrFail();
        $edition->update(['is_active' => false]);
        $judge = User::factory()->create(['role' => 'judge']);
        $score = JudgeScore::create(['edition_id' => $edition->id, 'judge_user_id' => $judge->id, 'participant_id' => 'P_API_900', 'stage' => 'Grand Final', 'score_type' => 'official', 'score' => [], 'total_score' => 175, 'submitted_at' => now()]);
        $this->withToken($token)->deleteJson('/api/super-admin/competition-editions/'.$edition->id, ['confirmation' => 'ya saya yakin'])->assertStatus(409);
        $this->withToken($token)->deleteJson('/api/super-admin/users/'.$judge->id)->assertStatus(409);
        $this->assertSame('175.00', $score->fresh()->total_score);
        $this->assertSame('legacy', $score->fresh()->formula_version);
        $this->assertDatabaseHas('users', ['id' => $judge->id]);
    }

    public function test_empty_inactive_edition_still_can_be_deleted(): void
    {
        $token = $this->adminToken();
        $edition = CompetitionEdition::create(['year' => 2027, 'name' => 'Fixture kosong', 'status' => 'draft', 'is_active' => false]);
        $this->withToken($token)->deleteJson('/api/super-admin/competition-editions/'.$edition->id, ['confirmation' => 'ya saya yakin'])->assertOk();
        $this->assertDatabaseMissing('competition_editions', ['id' => $edition->id]);
    }

    public function test_delete_requires_exact_confirmation_and_admin_role(): void
    {
        $token = $this->adminToken();
        $edition = CompetitionEdition::create(['year' => 2028, 'name' => 'Fixture kosong', 'status' => 'draft', 'is_active' => false]);
        foreach (['', 'Ya saya yakin', 'ya saya yakin ', 'ya  saya yakin'] as $confirmation) {
            $this->withToken($token)->deleteJson('/api/super-admin/competition-editions/'.$edition->id, ['confirmation' => $confirmation])->assertStatus(422);
            $this->assertDatabaseHas('competition_editions', ['id' => $edition->id]);
        }
        $judge = User::factory()->create(['role' => 'judge', 'account_status' => 'active']);
        $judgeToken = JWT::encode(['sub' => $judge->id, 'exp' => time() + 600], config('app.key'), 'HS256');
        $this->withToken($judgeToken)->deleteJson('/api/super-admin/competition-editions/'.$edition->id, ['confirmation' => 'ya saya yakin'])->assertStatus(403);
        $this->assertDatabaseHas('competition_editions', ['id' => $edition->id]);
    }

    public function test_activating_an_edition_does_not_open_registration_or_change_legacy_scores(): void
    {
        $token = $this->adminToken();
        $legacy = CompetitionEdition::where('year', 2026)->firstOrFail();
        $legacy->forceFill(['status' => 'registration_closed', 'is_active' => true])->save();
        $new = CompetitionEdition::create(['year' => 2030, 'name' => 'Fixture baru', 'status' => 'draft', 'is_active' => false]);
        $judge = User::factory()->create(['role' => 'judge']);
        $score = JudgeScore::create(['edition_id' => $legacy->id, 'judge_user_id' => $judge->id, 'participant_id' => 'P_API_901', 'stage' => 'Grand Final', 'score_type' => 'official', 'score' => [], 'total_score' => 125, 'submitted_at' => now()]);

        $this->withToken($token)->patchJson('/api/super-admin/competition-editions/'.$new->id, ['is_active' => true])->assertOk();
        $this->assertFalse($legacy->fresh()->is_active);
        $this->assertSame('draft', $new->fresh()->status);
        $this->assertFalse($new->fresh()->registrationIsOpen());

        $this->withToken($token)->patchJson('/api/super-admin/competition-editions/'.$legacy->id, ['is_active' => true])->assertOk();
        $this->assertTrue($legacy->fresh()->is_active);
        $this->assertSame('registration_closed', $legacy->fresh()->status);
        $this->assertFalse($legacy->fresh()->registrationIsOpen());
        $this->assertSame('125.00', $score->fresh()->total_score);
        $this->withToken($token)->deleteJson('/api/super-admin/competition-editions/'.$legacy->id, ['confirmation' => 'ya saya yakin'])->assertStatus(422);
    }
}
