<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PublicVoteCandidateSetting;
use App\Models\PublicVoteSetting;
use App\Models\User;
use App\Models\CompetitionEdition;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
/**
 * Controller layer entrypoint.
 * Handles HTTP request/response orchestration for this module.
 */

class PublicFinalistController extends Controller
{
    private function resolveVotePhoto(User $user, ?string $publicationPhoto): ?string
    {
        $profile = $user->participantProfile;
        $identityPhoto = is_string($profile?->identity?->photo) ? trim($profile->identity->photo) : null;

        foreach ([$publicationPhoto, $identityPhoto, $profile?->photo] as $candidate) {
            $value = trim((string) $candidate);
            if ($value === '' || str_contains($value, '/participant-documents/')) {
                continue;
            }

            if (! Str::startsWith($value, '/storage/')) {
                return $value;
            }

            return $value;
        }


        return null;
    }

    public function index(): JsonResponse
    {
        $edition = CompetitionEdition::active();
        if (! $edition) return response()->json(['message' => 'Belum ada edisi lomba aktif.', 'data' => [], 'total' => 0]);
        $participants = User::query()
            ->where('role', 'participant')
            ->whereHas('participantRegistrations', function ($query) use ($edition): void {
                // Untuk kebutuhan halaman vote publik, tampilkan peserta yang sudah lolos audisi
                // (minimal Top 20) hingga tahap final.
                $query->where('edition_id', $edition->id)
                    ->whereIn('selection_status', ['Top20', 'PreCamp', 'Camp', 'GrandFinal', 'Winner'])
                    ->where(function ($inner): void {
                        $inner
                            ->whereNull('eliminated_in_audition')
                            ->orWhere('eliminated_in_audition', false);
                    });
            })
            ->with([
                'participantProfile:id,user_id,participant_number,audition_number,participant_code,gender,selection_status,eliminated_in_audition',
                'participantProfile.identity:participant_profile_id,photo,instagram',
                'participantProfile.background:participant_profile_id,education_category,education_institution,education_degree,education_major,hobbies,skills,languages',
                'participantProfile.statement:participant_profile_id,experience,achievement',
                'participantDocuments' => fn ($query) => $query->where('edition_id', $edition->id),
                'participantRegistrations' => fn ($query) => $query->where('edition_id', $edition->id),
            ])
            ->orderBy('name')
            ->get(['id', 'name']);

        $settingsByParticipant = PublicVoteCandidateSetting::query()
            ->where('edition_id', $edition->id)
            ->whereIn('participant_user_id', $participants->pluck('id')->all())
            ->get()
            ->keyBy('participant_user_id');

        $publicationSetting = PublicVoteSetting::query()->where('edition_id', $edition->id)->first();

        $data = $participants->map(function (User $user) use ($settingsByParticipant, $publicationSetting): array {
            $profile = $user->participantProfile;
            $registration = $user->participantRegistrations->first();
            $setting = $settingsByParticipant->get($user->id);
            $photo = $this->resolveVotePhoto($user, $setting?->publication_photo);
            $identity = $profile?->identity;
            $background = $profile?->background;

            return [
                'id' => $user->id,
                'name' => $user->name,
                'participant_number' => $registration?->participant_number,
                'audition_number' => $registration?->audition_number,
                'participant_code' => $registration?->participant_code,
                'gender' => $registration?->gender ?? $profile?->gender,
                'photo' => $photo,
                'instagram' => $identity?->instagram ?? $profile?->instagram,
                'education_category' => $background?->education_category ?? $profile?->education_category,
                'education_institution' => $background?->education_institution ?? $profile?->education_institution,
                'education_degree' => $background?->education_degree ?? $profile?->education_degree,
                'education_major' => $background?->education_major ?? $profile?->education_major,
                // Hanya bidang profil publik yang disertakan, mengikuti publikasi finalis.
                'public_profile' => ($publicationSetting?->vote_top_published && ($setting?->is_enabled ?? true)) ? [
                    'hobbies' => $background?->hobbies,
                    'skills' => $background?->skills,
                    'languages' => $background?->languages,
                    'experience' => $profile?->statement?->experience,
                    'achievement' => $profile?->statement?->achievement,
                ] : null,
                'selection_status' => $registration?->selection_status,
                'vote_instagram_profile_url' => $setting?->instagram_profile_url,
                'vote_instagram_post_url' => $setting?->instagram_post_url,
                'vote_official_like_count' => $setting?->official_like_count,
                'vote_like_updated_at' => $setting?->like_updated_at?->toIso8601String(),
                'vote_is_enabled' => $setting?->is_enabled,
            ];
        })->values();

        return response()->json([
            'message' => 'Data finalis publik berhasil diambil.',
            'data' => $data,
            'total' => $data->count(),
            'vote_top_published' => (bool) ($publicationSetting?->vote_top_published ?? false),
            'vote_ranking_published' => (bool) ($publicationSetting?->vote_ranking_published ?? false),
            'judge_encik_published' => (bool) ($publicationSetting?->judge_encik_published ?? false),
            'judge_puan_published' => (bool) ($publicationSetting?->judge_puan_published ?? false),
            'judge_pair_published' => false,
            'judge_encik_display_mode' => (string) ($publicationSetting?->judge_encik_display_mode ?? 'name_only'),
            'judge_puan_display_mode' => (string) ($publicationSetting?->judge_puan_display_mode ?? 'name_only'),
            'judge_encik_winners' => $publicationSetting?->judge_encik_winners ?? [],
            'judge_puan_winners' => $publicationSetting?->judge_puan_winners ?? [],
            'judge_pair_rankings' => [],
        ]);
    }
}
