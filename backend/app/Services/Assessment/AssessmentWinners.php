<?php

namespace App\Services\Assessment;

use App\Models\CompetitionEdition;
use Brick\Math\BigRational;

final class AssessmentWinners
{
    public function __construct(private AssessmentRecap $recap) {}

    public function preview(CompetitionEdition $edition): array
    {
        $rows = collect($this->recap->build($edition)['data'])->filter(fn ($row) => in_array($row['selection_status'], ['GrandFinal', 'Winner'], true));
        $incomplete = $rows->filter(fn ($row) => ! in_array($row['gender'], ['Encik', 'Puan'], true) || ! $row['final_complete'])->values()->all();
        $ranking = [];
        $ties = [];
        foreach (['Encik', 'Puan'] as $gender) {
            $ordered = $rows->where('gender', $gender)->filter(fn ($row) => $row['final_complete'])
                ->sort(fn ($a, $b) => BigRational::of($b['final_score_fraction'])->compareTo(BigRational::of($a['final_score_fraction'])))->values();
            $ranking[$gender] = $ordered->values()->all();
            for ($index = 0; $index < min(3, $ordered->count() - 1); $index++) {
                if (BigRational::of($ordered[$index]['final_score_fraction'])->compareTo(BigRational::of($ordered[$index + 1]['final_score_fraction'])) === 0) {
                    $ties[$gender][] = ['position' => $index + 1, 'score' => $ordered[$index]['final_score']];
                }
            }
        }

        return ['ready' => $rows->isNotEmpty() && ! $incomplete && ! $ties, 'incomplete' => $incomplete, 'ties_at_winner_slots' => $ties,
            'ranking_encik' => $ranking['Encik'], 'ranking_puan' => $ranking['Puan']];
    }
}
