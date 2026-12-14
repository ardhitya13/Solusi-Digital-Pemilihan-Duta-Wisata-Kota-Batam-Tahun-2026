<?php

namespace App\Services\Assessment;

use App\Models\JudgeNote;
use App\Models\JudgeScore;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AssessmentSubmission
{
    public function __construct(private AssessmentState $state, private AssessmentAccess $access, private AssessmentCalculator $math) {}

    public function submit(int $editionId, User $actor, array $payload): JudgeScore
    {
        Validator::make($payload, [
            'edition_id' => ['required', 'integer', 'in:'.$editionId],
            'participant_id' => ['required', 'string', 'max:100'],
            'stage' => ['required', 'string'], 'score' => ['required', 'array', 'min:1'],
            'score_type' => ['sometimes', 'in:official'], 'note' => ['nullable', 'string', 'max:5000'],
        ])->validate();
        AssessmentRules::stage($payload['stage']);

        return $this->state->mutate($editionId, function ($edition, $stages, $now) use ($actor, $payload) {
            $this->state->assertDirectEditable($edition);
            $stage = $stages->firstWhere('stage', $payload['stage']);
            if (! $stage) {
                throw new HttpException(404, 'Tahap tidak ditemukan.');
            }
            $judge = $this->access->official($actor, $stage, $payload['judge_user_id'] ?? null);
            $registration = $this->access->participant($edition, $payload['participant_id'], $stage->stage);
            if (! $this->state->status($edition, $stage, $now)['can_submit']) {
                throw new HttpException(409, 'Penilaian belum siap atau di luar jadwal tahap aktif.');
            }
            $this->state->assertVersion($stage->config_version, $payload['config_version'] ?? null);
            if (JudgeScore::where('edition_id', $edition->id)->where('participant_id', $payload['participant_id'])->where('judge_user_id', $judge->id)->where('stage', $stage->stage)->where('score_type', 'official')->exists()) {
                throw new HttpException(409, 'Nilai resmi sudah disubmit. Gunakan koreksi admin.');
            }
            $criteria = $stage->criteria()->get()->toArray();
            $calculated = $this->math->score($criteria, $payload['score']);
            $record = new JudgeScore;
            $record->forceFill([
                'edition_id' => $edition->id, 'participant_id' => $payload['participant_id'],
                'participant_registration_id' => $registration->id, 'participant_name' => $registration->user?->name,
                'judge_user_id' => $judge->id, 'submitted_by_user_id' => $actor->id,
                'assessment_stage_id' => $stage->id, 'stage' => $stage->stage, 'score_type' => 'official',
                'formula_version' => AssessmentRules::FORMULA, 'config_version' => $stage->config_version,
                'score' => $calculated['values'], 'total_score' => $calculated['total'],
                'note' => isset($payload['note']) ? trim($payload['note']) : null, 'submitted_at' => $now,
            ])->save();
            $this->details($record, $criteria, $calculated['values']);

            return $record;
        });
    }

    public function correct(JudgeScore $target, User $actor, array $payload): JudgeScore
    {
        if (! in_array($actor->role, ['admin', 'super_admin'], true)) {
            throw new HttpException(403, 'Hanya admin dapat mengoreksi nilai.');
        }
        Validator::make($payload, [
            'edition_id' => ['required', 'integer', 'in:'.$target->edition_id],
            'score' => ['required', 'array', 'min:1'], 'reason' => ['required', 'string', 'min:5', 'max:3000'],
            'note' => ['nullable', 'string', 'max:5000'], 'revision_version' => ['required', 'integer', 'min:0'],
        ])->validate();

        return $this->state->mutate($target->edition_id, function ($edition) use ($target, $actor, $payload) {
            $this->state->assertDirectEditable($edition);
            $record = JudgeScore::where('edition_id', $edition->id)->lockForUpdate()->findOrFail($target->id);
            $revisionVersion = DB::table('judge_score_revisions')->where('judge_score_id', $record->id)->count();
            $this->state->assertVersion($revisionVersion, $payload['revision_version']);
            $oldDetails = $record->details()->orderBy('id')->get();
            $criteria = $oldDetails->map(fn ($d) => ['id' => $d->criterion_id, 'criterion_key' => $d->criterion_key, 'criterion_name' => $d->criterion_name_snapshot, 'criterion_weight' => $d->criterion_weight])->all();
            $calculated = $this->math->score($criteria, $payload['score']);
            DB::table('judge_score_revisions')->insert([
                'judge_score_id' => $record->id, 'edition_id' => $edition->id, 'actor_user_id' => $actor->id,
                'old_score' => json_encode($record->score, JSON_THROW_ON_ERROR), 'old_total_score' => $record->total_score,
                'old_note' => $record->note, 'old_details' => $oldDetails->toJson(), 'reason' => trim($payload['reason']),
                'new_score' => json_encode($calculated['values'], JSON_THROW_ON_ERROR), 'new_total_score' => $calculated['total'],
                'formula_version' => AssessmentRules::FORMULA, 'revised_at' => now('UTC'), 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
            ]);
            $record->score = $calculated['values'];
            $record->total_score = $calculated['total'];
            if (array_key_exists('note', $payload)) {
                $record->note = $payload['note'] === null ? null : trim($payload['note']);
            }
            $record->save();
            $record->details()->delete();
            $this->details($record, $criteria, $calculated['values']);

            return $record;
        });
    }

    private function details(JudgeScore $record, array $criteria, array $values): void
    {
        foreach ($criteria as $criterion) {
            $detail = $record->details()->make();
            $detail->forceFill([
                'participant_id' => $record->participant_id, 'judge_user_id' => $record->judge_user_id,
                'stage' => $record->stage, 'score_type' => 'official', 'criterion_id' => $criterion['id'],
                'criterion_key' => $criterion['criterion_key'], 'criterion_name_snapshot' => $criterion['criterion_name'],
                'criterion_weight' => $criterion['criterion_weight'], 'criterion_value' => $values[$criterion['criterion_key']],
                'weighted_value' => $values[$criterion['criterion_key']], 'submitted_at' => $record->submitted_at,
            ])->save();
        }
    }

    public function note(int $editionId, User $actor, array $payload): JudgeNote
    {
        Validator::make($payload, [
            'edition_id' => ['required', 'integer', 'in:'.$editionId],
            'participant_id' => ['required', 'string', 'max:100'], 'stage' => ['required', 'string'],
            'content' => ['required', 'string', 'max:5000'],
        ])->validate();
        AssessmentRules::stage($payload['stage']);

        return $this->state->mutate($editionId, function ($edition, $stages, $now) use ($actor, $payload) {
            $this->state->assertDirectEditable($edition);
            $stage = $stages->firstWhere('stage', $payload['stage']);
            if (! $stage) {
                throw new HttpException(404, 'Tahap tidak ditemukan.');
            }
            if ($actor->account_status !== 'active' || ! in_array($actor->role, ['judge', 'admin', 'super_admin'], true)
                || ($actor->role === 'judge' && ! $stage->assignments()->where('judge_user_id', $actor->id)->exists())) {
                throw new HttpException(403, 'Penilai tidak ditugaskan pada tahap ini.');
            }
            $registration = $this->access->participant($edition, $payload['participant_id'], $stage->stage);
            if (! $this->state->status($edition, $stage, $now)['can_write_note']) {
                throw new HttpException(409, 'Catatan hanya dapat disimpan selama jadwal tahap aktif.');
            }
            $this->state->assertVersion($stage->config_version, $payload['config_version'] ?? null);

            return JudgeNote::create([
                'edition_id' => $edition->id, 'participant_id' => $payload['participant_id'],
                'participant_name' => $registration->user?->name, 'stage' => $stage->stage,
                'author_user_id' => $actor->id, 'author_role' => $actor->role === 'judge' ? 'judge' : 'admin',
                'content' => trim($payload['content']), 'created_at_note' => $now,
            ]);
        });
    }
}
