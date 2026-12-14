<?php

namespace App\Services\Assessment;

use App\Models\CompetitionEdition;
use App\Models\ParticipantRegistration;
use Brick\Math\BigRational;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AssessmentTop20
{
    public function __construct(private AssessmentRecap $recap) {}

    public function preview(CompetitionEdition $edition): array
    {
        $rows = collect($this->recap->build($edition)['data'])->filter(fn ($row) => ! $row['eliminated_in_audition'] && in_array($row['selection_status'], ['Verified', 'TechnicalMeeting', 'Audition', 'Top20', 'PreCamp', 'Camp', 'GrandFinal', 'Winner'], true));
        $missing = $rows->filter(fn ($row) => ! in_array($row['gender'], ['Encik', 'Puan'], true) || ! $row['stages']['Audition']['complete'])->values()->all();
        $top = [];
        $ties = [];
        foreach (['Encik', 'Puan'] as $gender) {
            $ordered = $rows->where('gender', $gender)->filter(fn ($row) => $row['stages']['Audition']['complete'])
                ->sort(fn ($a, $b) => BigRational::of($b['audition_average_fraction'])->compareTo(BigRational::of($a['audition_average_fraction'])))->values();
            $top[$gender] = $ordered->take(10)->values()->all();
            if ($ordered->count() > 10 && BigRational::of($ordered[9]['audition_average_fraction'])->compareTo(BigRational::of($ordered[10]['audition_average_fraction'])) === 0) {
                $ties[$gender] = $ordered[9]['audition_average'];
            }
        }

        return ['ready' => $rows->isNotEmpty() && ! $missing && ! $ties, 'missing' => $missing, 'ties_at_quota' => $ties,
            'top_encik' => $top['Encik'], 'top_puan' => $top['Puan'], 'all_candidates' => $rows->values()->all()];
    }

    public function apply(CompetitionEdition $edition): array
    {
        return app(AssessmentState::class)->locked($edition->id, function ($lockedEdition): array {
            if (! $lockedEdition->is_active || $lockedEdition->status === 'archived') {
                throw new HttpException(409, 'Edisi tidak aktif untuk promosi.');
            }
            $preview = $this->preview($lockedEdition);
            if (! $preview['ready']) {
                throw new HttpException(409, 'Penilaian Audisi belum lengkap atau ada seri pada batas kuota.');
            }
            $promoted = [];
            foreach (['Encik' => 'ECK', 'Puan' => 'PUA'] as $gender => $prefix) {
                $key = $gender === 'Encik' ? 'top_encik' : 'top_puan';
                foreach ($preview[$key] as $index => $row) {
                    $rank = $index + 1;
                    $number = $gender === 'Encik' ? $rank * 2 - 1 : $rank * 2;
                    $promoted[$row['participant_user_id']] = sprintf('%s-%03d', $prefix, $number);
                }
            }
            foreach ($preview['all_candidates'] as $row) {
                $registration = ParticipantRegistration::where('edition_id', $lockedEdition->id)->where('user_id', $row['participant_user_id'])->firstOrFail();
                if (isset($promoted[$row['participant_user_id']])) {
                    $registration->update(['participant_code' => $promoted[$row['participant_user_id']], 'selection_status' => 'PreCamp',
                        'selection_status_note' => 'Lolos 20 besar audisi (otomatis).', 'selection_status_updated_at' => now('UTC'),
                        'eliminated_in_audition' => false, 'eliminated_at' => null]);
                } else {
                    $registration->update(['selection_status' => 'Rejected', 'selection_status_note' => 'Maaf, Anda tidak lolos tahap audisi. Silakan coba kembali tahun depan.',
                        'selection_status_updated_at' => now('UTC'), 'eliminated_in_audition' => true, 'eliminated_at' => now('UTC')]);
                }
            }

            return ['promoted_total' => count($promoted), 'rejected_total' => count($preview['all_candidates']) - count($promoted),
                'top_encik' => $preview['top_encik'], 'top_puan' => $preview['top_puan']];
        });
    }
}
