<?php

namespace App\Services\Assessment;

use App\Models\AssessmentStage;
use App\Models\CompetitionEdition;
use App\Models\ParticipantRegistration;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AssessmentAccess
{
    public function participant(CompetitionEdition $edition, string $participantId, string $stage): ParticipantRegistration
    {
        if (! preg_match('/^P_API_([1-9][0-9]*)$/D', $participantId, $match)) {
            throw new HttpException(404, 'Peserta tidak ditemukan pada edisi ini.');
        }
        $registration = ParticipantRegistration::query()->where('edition_id', $edition->id)->where('user_id', (int) $match[1])->first();
        if (! $registration) {
            throw new HttpException(404, 'Peserta tidak ditemukan pada edisi ini.');
        }
        if (! AssessmentRules::eligible($registration, $stage)) {
            throw new HttpException(403, 'Peserta tidak memenuhi kelayakan tahap ini.');
        }

        return $registration;
    }

    public function official(User $actor, AssessmentStage $stage, mixed $requestedJudge): User
    {
        if ($actor->account_status !== 'active') {
            throw new HttpException(403, 'Akun tidak aktif.');
        }
        if ($actor->role === 'judge') {
            if ($requestedJudge !== null && $requestedJudge !== $actor->id) {
                throw new HttpException(403, 'Juri hanya boleh mengirim nilai sendiri.');
            }
            $judgeId = $actor->id;
        } elseif (in_array($actor->role, ['admin', 'super_admin'], true)) {
            if (! is_int($requestedJudge)) {
                throw new HttpException(422, 'Pilih juri resmi yang ditugaskan.');
            }
            $judgeId = $requestedJudge;
        } else {
            throw new HttpException(403, 'Anda tidak berhak mengirim nilai.');
        }
        $assignment = $stage->assignments()->where('judge_user_id', $judgeId)->where('permission', 'official')->first();
        $judge = User::query()->where('role', 'judge')->where('account_status', 'active')->find($judgeId);
        if (! $assignment || ! $judge || $assignment->judge_type_snapshot === 'mentor') {
            throw new HttpException(403,'Penilai tidak ditugaskan sebagai penilai resmi tahap ini.');
        }

        return $judge;
    }
}
