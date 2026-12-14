<?php

namespace App\Services\Assessment;

use App\Models\ParticipantRegistration;
use Illuminate\Validation\ValidationException;

final class AssessmentRules
{
    public const STAGES = ['Audition', 'Pre Camp', 'Camp', 'Grand Final'];

    public const FORMULA = 'direct_v1';

    public static function stage(string $stage): void
    {
        if (! in_array($stage, self::STAGES, true)) {
            throw ValidationException::withMessages(['stage' => 'Tahap penilaian tidak valid.']);
        }
    }

    public static function eligible(ParticipantRegistration $registration, string $stage): bool
    {
        if ($registration->eliminated_in_audition || $registration->selection_status === 'Rejected') {
            return false;
        }
        $eligible = match ($stage) {
            'Audition' => ['Verified', 'TechnicalMeeting', 'Audition', 'Top20', 'PreCamp', 'Camp', 'GrandFinal', 'Winner'],
            'Pre Camp' => ['Top20', 'PreCamp', 'Camp', 'GrandFinal', 'Winner'],
            'Camp' => ['Camp', 'GrandFinal', 'Winner'],
            'Grand Final' => ['GrandFinal', 'Winner'],
            default => [],
        };

        return in_array($registration->selection_status, $eligible, true);
    }
}
