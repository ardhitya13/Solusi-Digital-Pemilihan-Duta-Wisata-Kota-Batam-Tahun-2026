<?php

namespace Tests\Feature;

use App\Models\CompetitionEdition;
use App\Models\User;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentExistingMutationRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function token(User $actor): string
    {
        return JWT::encode(['sub' => $actor->id, 'exp' => time() + 600], config('app.key'), 'HS256');
    }

    public function test_registration_verification_selection_and_vote_mutations_stay_scoped_to_active_edition(): void
    {
        CompetitionEdition::query()->where('is_active', true)->update(['is_active' => false]);
        $edition = CompetitionEdition::create([
            'year' => 2035, 'name' => 'Edisi sintetis regresi', 'status' => 'registration_open', 'is_active' => true,
        ]);
        $participant = User::factory()->create(['role' => 'participant', 'account_status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'account_status' => 'active']);

        $this->withToken($this->token($participant))
            ->postJson('/api/participant/registration/start')
            ->assertCreated()
            ->assertJsonPath('registration.edition_id', $edition->id);
        $this->assertDatabaseHas('participant_registrations', [
            'edition_id' => $edition->id, 'user_id' => $participant->id, 'status' => 'draft',
        ]);

        $this->withToken($this->token($admin))
            ->patchJson('/api/super-admin/participants/'.$participant->id.'/document-reviews', [
                'documents' => [['key' => 'identityCard', 'status' => 'verified', 'note' => 'Verifikasi sintetis']],
            ])->assertOk();
        $this->assertDatabaseHas('participant_documents', [
            'edition_id' => $edition->id, 'user_id' => $participant->id,
            'document_key' => 'identityCard', 'status' => 'verified',
        ]);

        $this->patchJson('/api/super-admin/participants/'.$participant->id.'/selection-status', [
            'selection_status' => 'Verified', 'selection_status_note' => 'Checklist sintetis',
        ])->assertOk();
        $this->assertDatabaseHas('participant_registrations', [
            'edition_id' => $edition->id, 'user_id' => $participant->id, 'selection_status' => 'Verified',
        ]);

        $this->postJson('/api/super-admin/vote/candidates/'.$participant->id, [
            'instagram_profile_url' => 'https://example.invalid/synthetic', 'official_like_count' => 7, 'is_enabled' => true,
        ])->assertOk();
        $this->assertDatabaseHas('public_vote_candidate_settings', [
            'edition_id' => $edition->id, 'participant_user_id' => $participant->id, 'official_like_count' => 7,
        ]);
        $this->patchJson('/api/super-admin/vote/publication', ['vote_top_published' => true])->assertOk();
        $this->assertDatabaseHas('public_vote_settings', [
            'edition_id' => $edition->id, 'vote_top_published' => true,
        ]);
    }
}
