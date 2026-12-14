<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JudgeScore;
use App\Models\CompetitionEdition;
use App\Models\JudgeScoreRevision;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
/**
 * Controller layer entrypoint.
 * Handles HTTP request/response orchestration for this module.
 */

class JudgeScoreController extends Controller
{
    private const ALLOWED_STAGES = ['Audition', 'Pre Camp', 'Camp', 'Grand Final'];

    private const ALLOWED_SCORE_TYPES = ['official', 'mentor_observation'];

    private const PROXY_SCORE_ROLES = ['admin', 'super_admin'];

    private const STAGE_CRITERIA = [
        'Audition' => [
            ['key' => 'auditionAppearanceEthicsConfidence', 'weight' => 25],
            ['key' => 'auditionCultureTourismKnowledge', 'weight' => 25],
            ['key' => 'auditionCommunicationForeignLanguage', 'weight' => 25],
            ['key' => 'auditionTalent', 'weight' => 25],
        ],
        'Pre Camp' => [
            ['key' => 'preCampAdministrationCompleteness', 'weight' => 10],
            ['key' => 'preCampEssayMotivation', 'weight' => 15],
            ['key' => 'preCampBatamKnowledge', 'weight' => 20],
            ['key' => 'preCampCommunicationPublicSpeaking', 'weight' => 20],
            ['key' => 'preCampEthicsPersonalityAppearance', 'weight' => 15],
            ['key' => 'preCampDigitalLiteracy', 'weight' => 10],
            ['key' => 'preCampCommitmentDiscipline', 'weight' => 10],
        ],
        'Camp' => [
            ['key' => 'campDisciplinePunctuality', 'weight' => 10],
            ['key' => 'campAttitudeEthics', 'weight' => 15],
            ['key' => 'campTourismCultureKnowledge', 'weight' => 20],
            ['key' => 'campPublicSpeakingStorytelling', 'weight' => 20],
            ['key' => 'campForeignLanguage', 'weight' => 10],
            ['key' => 'campTalentCreativity', 'weight' => 10],
            ['key' => 'campPersonalBrandingContent', 'weight' => 10],
            ['key' => 'campProblemSolving', 'weight' => 5],
        ],
        'Grand Final' => [
            ['key' => 'grandFinalAppearanceConfidence', 'weight' => 30],
            ['key' => 'grandFinalCultureTourismKnowledge', 'weight' => 40],
            ['key' => 'grandFinalPublicSpeaking', 'weight' => 30],
        ],
    ];

    private function toPayload(JudgeScore $score): array
    {
        $scoreMap = is_array($score->score) ? $score->score : [];
        $breakdown = $this->buildScoreBreakdown((string) $score->stage, $scoreMap);
        $direct = $score->formula_version === \App\Services\Assessment\AssessmentRules::FORMULA;
        if ($direct) {
            $breakdown = $score->details->map(fn ($detail) => [
                'key' => $detail->criterion_key, 'name' => $detail->criterion_name_snapshot,
                'weight' => $detail->criterion_weight, 'value' => $detail->criterion_value,
                'weighted' => $detail->weighted_value,
            ])->all();
        }

        return [
            'id' => $score->id,
            'formula_version' => $score->formula_version ?? 'legacy',
            'config_version' => $direct ? $score->config_version : null,
            'revision_version' => $direct ? DB::table('judge_score_revisions')->where('judge_score_id', $score->id)->count() : null,
            'participant_id' => $score->participant_id,
            'participant_name' => $score->participant_name,
            'judge_user_id' => $score->judge_user_id,
            'judge_name' => $score->judge?->name,
            'stage' => $score->stage,
            'score_type' => $score->score_type,
            'score' => $score->score,
            'score_breakdown' => $breakdown,
            'total_score' => (float) $score->total_score,
            'note' => $score->note,
            'submitted_at' => $score->submitted_at?->toISOString(),
            'created_at' => $score->created_at?->toISOString(),
            'updated_at' => $score->updated_at?->toISOString(),
        ];
    }

    /**
     * @param array<string, mixed> $scoreMap
     * @return array<int, array<string, float|string>>
     */
    private function buildScoreBreakdown(string $stage, array $scoreMap): array
    {
        $criteria = self::STAGE_CRITERIA[$stage] ?? [];
        $items = [];

        foreach ($criteria as $criterion) {
            $key = (string) ($criterion['key'] ?? '');
            $weight = (float) ($criterion['weight'] ?? 0);
            $value = (float) ($scoreMap[$key] ?? 0);
            $weighted = round(($value * $weight) / 100, 2);

            $items[] = [
                'key' => $key,
                'weight' => $weight,
                'value' => $value,
                'weighted' => $weighted,
            ];
        }

        return $items;
    }

    /**
     * @param array<string, mixed> $scoreMap
     */
    private function validateScoreByStage(string $stage, array $scoreMap): ?array
    {
        $criteria = self::STAGE_CRITERIA[$stage] ?? [];
        $allowedKeys = array_map(
            static fn (array $item): string => (string) $item['key'],
            $criteria
        );

        $submittedKeys = array_keys($scoreMap);
        $unknownKeys = array_values(array_diff($submittedKeys, $allowedKeys));
        if (! empty($unknownKeys)) {
            return [
                'score' => ['Ada kriteria nilai yang tidak valid untuk tahap '.$stage.'.'],
            ];
        }

        $missingKeys = array_values(array_diff($allowedKeys, $submittedKeys));
        if (! empty($missingKeys)) {
            return [
                'score' => ['Semua kriteria tahap '.$stage.' wajib diisi.'],
            ];
        }

        foreach ($allowedKeys as $key) {
            $value = $scoreMap[$key] ?? null;
            if (! is_numeric($value)) {
                return ['score' => ['Nilai untuk '.$key.' harus berupa angka.']];
            }

            $numeric = (float) $value;
            if ($numeric < 0 || $numeric > 100) {
                return ['score' => ['Nilai untuk '.$key.' harus di rentang 0 - 100.']];
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $scoreMap
     */
    private function calculateTotalByStage(string $stage, array $scoreMap): float
    {
        $criteria = self::STAGE_CRITERIA[$stage] ?? [];
        $total = 0.0;

        foreach ($criteria as $criterion) {
            $key = (string) $criterion['key'];
            $weight = (float) $criterion['weight'];
            $value = (float) ($scoreMap[$key] ?? 0);
            $total += ($value * $weight) / 100;
        }

        return round($total, 2);
    }

    /**
     * @param array<string, mixed> $scoreMap
     */
    private function syncScoreDetails(JudgeScore $record, string $stage, string $scoreType, array $scoreMap): void
    {
        $criteria = self::STAGE_CRITERIA[$stage] ?? [];

        $record->details()->delete();

        if (empty($criteria)) {
            return;
        }

        $now = Carbon::now();
        $rows = [];

        foreach ($criteria as $criterion) {
            $key = (string) ($criterion['key'] ?? '');
            $weight = (float) ($criterion['weight'] ?? 0);
            $value = (float) ($scoreMap[$key] ?? 0);
            $weighted = round(($value * $weight) / 100, 2);

            $rows[] = [
                'judge_score_id' => (int) $record->id,
                'participant_id' => (string) $record->participant_id,
                'judge_user_id' => (int) $record->judge_user_id,
                'stage' => $stage,
                'score_type' => $scoreType,
                'criterion_key' => $key,
                'criterion_weight' => $weight,
                'criterion_value' => $value,
                'weighted_value' => $weighted,
                'submitted_at' => $record->submitted_at,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (! empty($rows)) {
            $record->details()->insert($rows);
        }
    }

    private function canJudgeScoreStage(User $judgeUser, string $stage): bool
    {
        $assignedStages = $judgeUser->judge_assigned_stages;
        if (! is_array($assignedStages) || empty($assignedStages)) {
            return true;
        }

        return in_array($stage, $assignedStages, true);
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User|null $authUser */
        $authUser = $request->attributes->get('auth_user');
        $authRole = $authUser?->role ?? null;

        $validator = Validator::make($request->query(), [
            'stage' => ['nullable', Rule::in(self::ALLOWED_STAGES)],
            'participant_id' => ['nullable', 'string', 'max:100'],
            'score_type' => ['nullable', Rule::in(self::ALLOWED_SCORE_TYPES)],
            'judge_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $payload = $validator->validated();
        $edition = $request->filled('edition_id')
            ? CompetitionEdition::query()->find((int) $request->query('edition_id'))
            : CompetitionEdition::active();
        if (! $edition) return response()->json(['message' => 'Edisi lomba tidak ditemukan.'], 404);
        $query = JudgeScore::query()->with('judge:id,name')->where('edition_id', $edition->id);

        if ($authRole === 'judge') {
            $query->where('judge_user_id', $authUser?->id);
        } elseif (array_key_exists('judge_user_id', $payload)) {
            $query->where('judge_user_id', (int) $payload['judge_user_id']);
        }

        if (array_key_exists('stage', $payload)) {
            $query->where('stage', $payload['stage']);
        }
        if (array_key_exists('participant_id', $payload)) {
            $query->where('participant_id', trim((string) $payload['participant_id']));
        }
        if (array_key_exists('score_type', $payload)) {
            $query->where('score_type', $payload['score_type']);
        }

        $scores = $query
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'message' => 'Data nilai juri berhasil diambil.',
            'data' => $scores->map(fn (JudgeScore $score): array => $this->toPayload($score))->values(),
            'total' => $scores->count(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var User|null $authUser */
        $authUser = $request->attributes->get('auth_user');
        $authRole = $authUser?->role;
        if (! $authUser || ! in_array($authRole, ['judge', ...self::PROXY_SCORE_ROLES], true)) {
            return response()->json([
                'message' => 'Akun ini tidak memiliki akses untuk mengirim nilai.',
            ], 403);
        }

        $edition = $request->filled('edition_id')
            ? CompetitionEdition::query()->find((int) $request->input('edition_id'))
            : CompetitionEdition::active();
        if (! $edition) return response()->json(['message' => 'Edisi lomba aktif tidak ditemukan.'], 422);
        if ($edition->assessment_formula === \App\Services\Assessment\AssessmentRules::FORMULA) {
            $record = app(\App\Services\Assessment\AssessmentSubmission::class)->submit($edition->id, $authUser, app(\App\Services\Assessment\AssessmentJson::class)->payload($request));
            return response()->json(['message' => 'Nilai juri berhasil disimpan.', 'data' => $this->toPayload($record->load('judge:id,name'))], 201);
        }

        $validator = Validator::make($request->all(), [
            'edition_id' => ['nullable', 'integer', 'exists:competition_editions,id'],
            'participant_id' => ['required', 'string', 'max:100'],
            'participant_name' => ['nullable', 'string', 'max:255'],
            'stage' => ['required', Rule::in(self::ALLOWED_STAGES)],
            'score_type' => ['nullable', Rule::in(self::ALLOWED_SCORE_TYPES)],
            'judge_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'score' => ['required', 'array', 'min:1'],
            'score.*' => ['required', 'numeric', 'min:0', 'max:100'],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Validasi gagal.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $payload = $validator->validated();
        $stage = (string) $payload['stage'];
        $scoreMap = is_array($payload['score']) ? $payload['score'] : [];

        $targetJudge = null;
        if ($authRole === 'judge') {
            if (isset($payload['judge_user_id']) && (int) $payload['judge_user_id'] !== (int) $authUser->id) {
                return response()->json([
                    'message' => 'Juri hanya boleh mengirim nilai untuk akunnya sendiri.',
                ], 403);
            }
            $targetJudge = $authUser;
        } else {
            if (! array_key_exists('judge_user_id', $payload)) {
                return response()->json([
                    'message' => 'Validasi gagal.',
                    'errors' => [
                        'judge_user_id' => ['Pilih akun juri yang akan dipakai untuk input nilai.'],
                    ],
                ], 422);
            }

            $targetJudge = User::query()->find((int) $payload['judge_user_id']);
            if (! $targetJudge || $targetJudge->role !== 'judge') {
                return response()->json([
                    'message' => 'Validasi gagal.',
                    'errors' => [
                        'judge_user_id' => ['Akun yang dipilih bukan akun juri.'],
                    ],
                ], 422);
            }
        }

        if (! $this->canJudgeScoreStage($targetJudge, $stage)) {
            return response()->json([
                'message' => 'Validasi gagal.',
                'errors' => [
                    'stage' => ['Juri terpilih tidak memiliki hak akses pada tahap '.$stage.'.'],
                ],
            ], 422);
        }

        $criteriaErrors = $this->validateScoreByStage($stage, $scoreMap);
        if ($criteriaErrors) {
            return response()->json([
                'message' => 'Validasi gagal.',
                'errors' => $criteriaErrors,
            ], 422);
        }

        $totalScore = $this->calculateTotalByStage($stage, $scoreMap);
        $scoreType = (string) ($payload['score_type'] ?? 'official');
        $participantId = trim((string) $payload['participant_id']);

        $existingScore = JudgeScore::query()
            ->where('edition_id', $edition->id)
            ->where('participant_id', $participantId)
            ->where('judge_user_id', (int) $targetJudge->id)
            ->where('stage', $stage)
            ->where('score_type', $scoreType)
            ->first();

        if ($existingScore) {
            $existingScore->load('judge:id,name');

            return response()->json([
                'message' => 'Nilai juri untuk peserta dan tahap ini sudah disubmit, sehingga terkunci. Pilih akun juri lain jika ingin input nilai baru.',
                'data' => $this->toPayload($existingScore),
            ], 409);
        }

        $record = DB::transaction(function () use ($payload, $participantId, $targetJudge, $stage, $scoreType, $scoreMap, $totalScore, $edition): JudgeScore {
            $scoreRecord = JudgeScore::query()->create([
                'edition_id' => $edition->id,
                'participant_id' => $participantId,
                'judge_user_id' => (int) $targetJudge->id,
                'stage' => $stage,
                'score_type' => $scoreType,
                'participant_name' => isset($payload['participant_name'])
                    ? trim((string) $payload['participant_name'])
                    : null,
                'score' => $scoreMap,
                'total_score' => $totalScore,
                'note' => isset($payload['note']) ? trim((string) $payload['note']) : null,
                'submitted_at' => Carbon::now(),
            ]);

            $this->syncScoreDetails($scoreRecord, $stage, $scoreType, $scoreMap);

            return $scoreRecord;
        });

        $record->load('judge:id,name');

        return response()->json([
            'message' => 'Nilai juri berhasil disimpan ke database.',
            'data' => $this->toPayload($record),
        ], 201);
    }

    public function correct(Request $request, int $id): JsonResponse
    {
        $authUser = $request->attributes->get('auth_user');
        $record = JudgeScore::query()->find($id);
        if (! $record) return response()->json(['message' => 'Nilai tidak ditemukan.'], 404);
        if ($record->formula_version === \App\Services\Assessment\AssessmentRules::FORMULA) {
            $record = app(\App\Services\Assessment\AssessmentSubmission::class)->correct($record, $authUser, app(\App\Services\Assessment\AssessmentJson::class)->payload($request));
            return response()->json(['message' => 'Nilai berhasil dikoreksi dengan riwayat.', 'data' => $this->toPayload($record->load('judge:id,name'))]);
        }

        $validator = Validator::make($request->all(), [
            'score' => ['required', 'array', 'min:1'],
            'score.*' => ['required', 'numeric', 'min:0', 'max:100'],
            'note' => ['nullable', 'string', 'max:5000'],
            'reason' => ['required', 'string', 'min:5', 'max:3000'],
        ]);
        if ($validator->fails()) return response()->json(['message' => 'Validasi gagal.', 'errors' => $validator->errors()], 422);
        $payload = $validator->validated();
        $scoreMap = $payload['score'];
        $criteriaErrors = $this->validateScoreByStage((string) $record->stage, $scoreMap);
        if ($criteriaErrors) return response()->json(['message' => 'Validasi gagal.', 'errors' => $criteriaErrors], 422);
        $totalScore = $this->calculateTotalByStage((string) $record->stage, $scoreMap);

        DB::transaction(function () use ($record, $authUser, $payload, $scoreMap, $totalScore): void {
            JudgeScoreRevision::query()->create([
                'judge_score_id' => $record->id,
                'edition_id' => $record->edition_id,
                'actor_user_id' => $authUser?->id,
                'old_score' => $record->score,
                'old_total_score' => $record->total_score,
                'old_note' => $record->note,
                'reason' => trim((string) $payload['reason']),
                'revised_at' => Carbon::now(),
            ]);
            $record->score = $scoreMap;
            $record->total_score = $totalScore;
            $record->note = isset($payload['note']) ? trim((string) $payload['note']) : $record->note;
            $record->submitted_at = Carbon::now();
            $record->save();
            $this->syncScoreDetails($record, (string) $record->stage, (string) $record->score_type, $scoreMap);
        });

        return response()->json(['message' => 'Nilai berhasil dikoreksi dan nilai sebelumnya disimpan dalam riwayat.', 'data' => $this->toPayload($record->fresh()->load('judge:id,name'))]);
    }
}
