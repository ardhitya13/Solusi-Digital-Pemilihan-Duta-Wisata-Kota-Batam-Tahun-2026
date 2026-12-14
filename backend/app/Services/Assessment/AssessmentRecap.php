<?php

namespace App\Services\Assessment;

use App\Models\AssessmentStage;
use App\Models\CompetitionEdition;
use App\Models\JudgeScore;
use App\Models\JudgeNote;
use App\Models\ParticipantRegistration;
use Brick\Math\BigRational;

final class AssessmentRecap
{
    public function __construct(private AssessmentCalculator $math) {}

    public function build(CompetitionEdition $edition): array
    {
        $stages = AssessmentStage::where('edition_id', $edition->id)->with(['criteria', 'assignments.judge'])->get()->keyBy('stage');
        $registrations = ParticipantRegistration::where('edition_id', $edition->id)->with('user:id,name')->get();
        $scores = JudgeScore::where('edition_id', $edition->id)->where('formula_version', AssessmentRules::FORMULA)
            ->where('score_type', 'official')->get()->groupBy(fn ($s) => $s->participant_id.'|'.$s->stage);
        $notes = JudgeNote::where('edition_id', $edition->id)->with('author:id,name')->orderBy('id')->get()->groupBy(fn ($n) => $n->participant_id.'|'.$n->stage);
        $rows = [];
        foreach ($registrations as $registration) {
            $participantId = 'P_API_'.$registration->user_id;
            $stageResults = [];
            $stageAverages = [];
            foreach (AssessmentRules::STAGES as $key) {
                $stage = $stages->get($key);
                if (! $stage || $stage->assessment_mode !== 'numeric') {
                    $stageNotes = $notes->get($participantId.'|'.$key, collect())->map(fn ($note) => [
                        'author' => $note->author?->name ?? $note->author_name_override ?? 'Penilai',
                        'content' => $note->content,
                    ])->values()->all();
                    $stageResults[$key] = ['required' => 0, 'submitted' => 0, 'complete' => false, 'missing_judge_ids' => [],
                        'average' => null, 'mode' => $stage?->assessment_mode, 'notes' => $stageNotes];

                    continue;
                }
                $required = $stage->assignments->where('permission', 'official')->pluck('judge_user_id')->all();
                $participantScores = $scores->get($participantId.'|'.$key, collect())->keyBy('judge_user_id');
                $totals = $participantScores->map(fn ($s) => $s->total_score)->all();
                $result = $this->math->stageResult($required, $totals);
                $stageAverages[$key] = $result['average'];
                $criteriaAverages = [];
                foreach ($stage->criteria as $criterion) {
                    $values = $participantScores->map(fn ($s) => $s->score[$criterion->criterion_key] ?? null)->all();
                    $criterionResult = $this->math->stageResult($required, $values);
                    $criteriaAverages[$criterion->criterion_key] = $criterionResult['average'] ? $this->math->display($criterionResult['average']) : null;
                }
                $stageResults[$key] = [
                    'required' => $result['required'], 'submitted' => $result['submitted'],
                    'missing_judge_ids' => $result['missing_judge_ids'], 'complete' => $result['complete'],
                    'average' => $result['average'] ? $this->math->display($result['average']) : null,
                    'judge_scores' => collect($required)->map(fn ($id) => $totals[$id] ?? null)->all(),
                    'criteria_average' => $criteriaAverages,
                    'mode' => 'numeric',
                ];
            }
            $weighted = [];
            foreach (AssessmentRules::STAGES as $key) {
                $stage = $stages->get($key);
                $weighted[] = ['weight' => $stage?->stage_weight ?? '0', 'average' => $stageAverages[$key] ?? null];
            }
            $final = $edition->assessment_weights_saved_at ? $this->math->finalResult($weighted, $registration->admin_score_adjustment ?? '0') : ['complete' => false, 'base' => null, 'adjustment' => BigRational::of(0), 'adjusted' => null];
            $rows[] = [
                'participant_id' => $participantId, 'participant_user_id' => $registration->user_id,
                'participant_name' => $registration->user?->name, 'participant_number' => $registration->participant_code ?? $registration->audition_number,
                'gender' => $registration->gender, 'selection_status' => $registration->selection_status,
                'eliminated_in_audition' => (bool) $registration->eliminated_in_audition,
                'stages' => $stageResults, 'audition_average' => $stageResults['Audition']['average'],
                'audition_average_fraction' => isset($stageAverages['Audition']) && $stageAverages['Audition'] ? (string) $stageAverages['Audition'] : null,
                'final_complete' => $final['complete'],
                'final_score_base' => $final['base'] ? $this->math->display($final['base']) : null,
                'admin_score_adjustment' => $this->math->display($final['adjustment']),
                'final_score' => $final['adjusted'] ? $this->math->display($final['adjusted']) : null,
                'final_score_fraction' => $final['adjusted'] ? (string) $final['adjusted'] : null,
            ];
        }

        return [
            'meta' => [
                'formula_version' => AssessmentRules::FORMULA,
                'edition_year' => $edition->year,
                'stage_weights' => $stages->mapWithKeys(fn ($s) => [$s->stage => $s->stage_weight])->all(),
                'criteria' => $stages->mapWithKeys(fn ($s) => [$s->stage => $s->criteria->map(fn ($c) => $c->only(['criterion_key', 'criterion_name', 'criterion_weight', 'sort_order']))->all()])->all(),
                'stage_judges' => $stages->mapWithKeys(fn ($s) => [$s->stage => $s->assignments->where('permission', 'official')->map(fn ($a) => ['id' => $a->judge_user_id, 'name' => $a->judge?->name])->values()->all()])->all(),
            ],
            'data' => $rows,
        ];
    }
}
