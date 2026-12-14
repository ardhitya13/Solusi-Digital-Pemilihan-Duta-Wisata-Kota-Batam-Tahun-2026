<?php

namespace App\Services\Assessment;

use App\Models\AssessmentStage;
use App\Models\CompetitionEdition;
use App\Models\JudgeScore;
use App\Models\JudgeScoreRevision;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AssessmentState
{
    /** The same edition -> stage-id ordering is used for every new configuration/score mutation. */
    public function locked(int $editionId, callable $operation): mixed
    {
        return DB::transaction(function () use ($editionId, $operation) {
            $edition = CompetitionEdition::query()->lockForUpdate()->findOrFail($editionId);
            $stages = AssessmentStage::query()->where('edition_id', $editionId)->orderBy('id')->lockForUpdate()->get();
            $now = CarbonImmutable::now('UTC');
            if ($edition->assessment_formula === AssessmentRules::FORMULA) {
                $this->applyLocks($edition, $stages, $now);
            }

            return $operation($edition, $stages, $now);
        }, 3);
    }

    public function synchronize(int $editionId): void
    {
        $this->locked($editionId, static fn () => null);
    }

    /** Commit observed time locks even if a subsequent validation rejects an edit. */
    public function mutate(int $editionId, callable $operation): mixed
    {
        $this->synchronize($editionId);

        return $this->locked($editionId, $operation);
    }

    private function applyLocks(CompetitionEdition $edition, Collection $stages, CarbonImmutable $now): void
    {
        $scoreStages = JudgeScore::query()->where('edition_id', $edition->id)->distinct()->pluck('stage')->all();
        $hasOfficial = JudgeScore::query()->where('edition_id', $edition->id)->where('score_type', 'official')->exists();
        $revisionStages = JudgeScoreRevision::query()->join('judge_scores', 'judge_scores.id', '=', 'judge_score_revisions.judge_score_id')
            ->where('judge_score_revisions.edition_id', $edition->id)->distinct()->pluck('judge_scores.stage')->all();
        $global = $hasOfficial;
        foreach ($stages as $stage) {
            $started = $stage->start_at && $now->greaterThanOrEqualTo($stage->start_at);
            $evidence = in_array($stage->stage, $scoreStages, true) || in_array($stage->stage, $revisionStages, true);
            if (! $stage->locked_at && ($started || $evidence)) {
                $stage->locked_at = $started ? $stage->start_at : $now;
                $stage->config_version++;
                $stage->save();
            }
            if ($stage->assessment_mode === 'numeric' && $stage->locked_at) {
                $global = true;
            }
        }
        if ($global && ! $edition->assessment_locked_at) {
            $edition->assessment_locked_at = $now;
            $edition->assessment_version++;
            $edition->save();
        }
    }

    public function assertDirectEditable(CompetitionEdition $edition): void
    {
        if ($edition->assessment_formula !== AssessmentRules::FORMULA) {
            throw new HttpException(409, 'Edisi legacy hanya dapat dibaca melalui konfigurasi baru.');
        }
        if ($edition->status === 'archived') {
            throw new HttpException(409, 'Edisi arsip hanya dapat dibaca.');
        }
    }

    public function assertVersion(int $actual, mixed $submitted): void
    {
        if (! is_int($submitted) || $submitted !== $actual) {
            throw new HttpException(409, 'Konfigurasi telah berubah. Muat ulang data terbaru.');
        }
    }

    public function assertStageEditable(CompetitionEdition $edition, AssessmentStage $stage): void
    {
        $this->assertDirectEditable($edition);
        if ($stage->locked_at) {
            throw new HttpException(409, 'Tahap sudah terkunci; perubahan jadwal tidak membuka konfigurasi.');
        }
    }

    public function stageReady(CompetitionEdition $edition, AssessmentStage $stage): bool
    {
        if (! $edition->assessment_weights_saved_at) {
            return false;
        }
        $stage->loadMissing(['criteria', 'assignments']);
        if ($stage->assessment_mode === 'notes') {
            return $stage->assignments->isNotEmpty();
        }
        if ($stage->assessment_mode !== 'numeric' || ! $stage->criteria_saved_at) {
            return false;
        }
        if (! $stage->assignments->contains('permission', 'official') || $stage->criteria->isEmpty()) {
            return false;
        }
        $calculator = new AssessmentCalculator;
        $sum = 0;
        foreach ($stage->criteria as $criterion) {
            $sum += $calculator->units($criterion->criterion_weight, 'criteria', 1);
        }

        return $sum === 10000;
    }

    public function status(CompetitionEdition $edition, AssessmentStage $stage, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $direct = $edition->assessment_formula === AssessmentRules::FORMULA;
        $archived = $edition->status === 'archived';
        $ready = $direct && $this->stageReady($edition, $stage);
        $inWindow = $stage->start_at && $stage->end_at && $now->greaterThanOrEqualTo($stage->start_at) && $now->lessThan($stage->end_at);
        $reason = ! $direct ? 'legacy' : ($archived ? 'archived' : ($stage->locked_at ? 'stage_locked' : null));

        return [
            'can_edit' => $direct && ! $archived && ! $stage->locked_at,
            'can_submit' => $direct && ! $archived && $edition->is_active && $ready && $inWindow && $stage->assessment_mode === 'numeric',
            'can_write_note' => $direct && ! $archived && $edition->is_active && $ready && $inWindow,
            'ready' => $ready, 'lock_reason' => $reason,
            'locked_at' => $stage->locked_at?->toIso8601String(), 'server_time' => $now->toIso8601String(),
            'config_version' => $stage->config_version,
        ];
    }
}
