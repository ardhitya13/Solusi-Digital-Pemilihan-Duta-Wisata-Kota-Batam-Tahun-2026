<?php

namespace Tests\Feature;

use App\Models\CompetitionEdition;
use App\Models\PublicVoteCandidateSetting;
use App\Models\PublicVoteSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicParticipantProfileTest extends TestCase
{
    use RefreshDatabase;

    private function finalist(): User
    {
        $edition = CompetitionEdition::active();
        $user = User::factory()->create(['role' => 'participant', 'phone' => '081234567890']);
        $user->participantRegistrations()->create([
            'edition_id' => $edition->id,
            'selection_status' => 'Top20',
            'gender' => 'Encik',
            'participant_code' => 'E01',
        ]);
        $user->participantProfile()->create([
            'hobbies' => 'Membaca dan fotografi',
            'skills' => 'Public speaking',
            'languages' => 'Indonesia, Inggris',
            'experience' => 'Relawan pariwisata',
            'achievement' => 'Juara pidato',
            'education_institution' => 'Politeknik Negeri Batam',
            'national_id' => '1234567890123456',
            'domicile_address' => 'Alamat pribadi peserta',
            'parent_phone' => '089876543210',
        ]);
        PublicVoteSetting::updateOrCreate(
            ['edition_id' => $edition->id],
            ['vote_top_published' => true],
        );

        return $user;
    }

    public function test_guest_can_read_public_profile_without_private_biodata(): void
    {
        $user = $this->finalist();

        $response = $this->getJson('/api/public/finalists')->assertOk()
            ->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.education_institution', 'Politeknik Negeri Batam')
            ->assertJsonPath('data.0.public_profile', [
                'hobbies' => 'Membaca dan fotografi',
                'skills' => 'Public speaking',
                'languages' => 'Indonesia, Inggris',
                'experience' => 'Relawan pariwisata',
                'achievement' => 'Juara pidato',
            ]);

        foreach (['email', 'phone', 'national_id', 'domicile_address', 'parent_phone', 'participant_documents'] as $field) {
            $response->assertJsonMissingPath('data.0.'.$field);
        }
        foreach ([$user->email, '081234567890', '1234567890123456', 'Alamat pribadi peserta', '089876543210'] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $response->getContent());
        }
    }

    public function test_profile_is_hidden_when_publication_is_off_or_candidate_is_disabled(): void
    {
        $user = $this->finalist();
        $setting = PublicVoteSetting::where('edition_id', CompetitionEdition::active()->id)->firstOrFail();
        $setting->update(['vote_top_published' => false]);
        $this->getJson('/api/public/finalists')->assertOk()->assertJsonPath('data.0.public_profile', null);

        $setting->update(['vote_top_published' => true]);
        PublicVoteCandidateSetting::create([
            'edition_id' => $setting->edition_id,
            'participant_user_id' => $user->id,
            'is_enabled' => false,
        ]);
        $this->getJson('/api/public/finalists')->assertOk()->assertJsonPath('data.0.public_profile', null);
    }

    public function test_ineligible_or_eliminated_participants_are_not_public(): void
    {
        $user = $this->finalist();
        $registration = $user->participantRegistrations()->firstOrFail();
        $registration->update(['selection_status' => 'Audition']);
        $this->getJson('/api/public/finalists')->assertOk()->assertJsonCount(0, 'data');

        $registration->update(['selection_status' => 'Top20', 'eliminated_in_audition' => true]);
        $this->getJson('/api/public/finalists')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_missing_profile_details_are_returned_as_null(): void
    {
        $user = $this->finalist();
        $user->participantProfile->background()->delete();
        $user->participantProfile->statement()->delete();
        $this->getJson('/api/public/finalists')->assertOk()
            ->assertJsonPath('data.0.public_profile.hobbies', null)
            ->assertJsonPath('data.0.public_profile.achievement', null);
    }

    public function test_profiles_from_an_inactive_edition_are_not_public(): void
    {
        $this->finalist();
        CompetitionEdition::query()->update(['is_active' => false]);
        CompetitionEdition::create(['year' => 2027, 'name' => 'Edisi berikutnya', 'is_active' => true]);
        $this->getJson('/api/public/finalists')->assertOk()->assertJsonCount(0, 'data');
    }
}
