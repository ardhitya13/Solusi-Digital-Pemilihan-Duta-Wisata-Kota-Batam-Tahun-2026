<?php

namespace App\Services\Assessment;

use App\Models\AssessmentStage;
use App\Models\CompetitionEdition;
use App\Models\ParticipantRegistration;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class AssessmentConfiguration
{
    public function __construct(private AssessmentState $state, private AssessmentCalculator $math) {}

    public function initialize(CompetitionEdition $edition): void
    {
        if ($edition->assessment_formula !== AssessmentRules::FORMULA) {
            throw new HttpException(409, 'Konfigurasi legacy tidak dapat diinisialisasi ulang.');
        }
        foreach (AssessmentRules::STAGES as $stage) {
            AssessmentStage::firstOrCreate(
                ['edition_id' => $edition->id, 'stage' => $stage], ['assessment_mode' => $stage === 'Pre Camp' ? null : 'numeric']
            );
        }
    }

    public function read(int $editionId, User $actor): array
    {
        return $this->state->locked($editionId, function ($edition, $stages, $now) use ($actor, $editionId): array {
            $stages->load(['criteria', 'assignments.judge']);
            $admin = in_array($actor->role, ['admin', 'super_admin'], true);
            if (! $admin && $actor->role !== 'judge') {
                throw new HttpException(403, 'Anda tidak memiliki akses.');
            }
            $registrations = ParticipantRegistration::where('edition_id', $editionId)->get();
            $rows = [];
            foreach ($stages as $stage) {
                if (! $admin && ! $stage->assignments->contains('judge_user_id', $actor->id)) {
                    continue;
                }
                $status = $this->state->status($edition, $stage, $now);
                if (! $admin) {
                    $permission = $stage->assignments->firstWhere('judge_user_id', $actor->id)?->permission;
                    $status['can_submit'] = $status['can_submit'] && $permission === 'official';
                    $status['can_edit'] = false;
                }
                $rows[] = [
                    'stage' => $stage->stage, 'assessment_mode' => $stage->assessment_mode, 'stage_weight' => $stage->stage_weight,
                    'start_at' => $stage->start_at?->toIso8601String(), 'end_at' => $stage->end_at?->toIso8601String(),
                    'criteria_saved' => $stage->criteria_saved_at !== null,
                    'eligible_participant_ids' => $registrations->filter(fn ($registration) => AssessmentRules::eligible($registration, $stage->stage))
                        ->map(fn ($registration) => 'P_API_'.$registration->user_id)->values()->all(),
                    'criteria' => $stage->criteria->map(fn ($c) => $c->only(['id', 'criterion_key', 'criterion_name', 'criterion_weight', 'sort_order']))->values()->all(),
                    'assignments' => $stage->assignments->filter(fn ($a) => $admin || $a->judge_user_id === $actor->id)->map(fn ($a) => [
                        'judge_user_id' => $a->judge_user_id, 'judge_name' => $a->judge?->name, 'permission' => $a->permission, 'judge_type' => $a->judge_type_snapshot,
                    ])->values()->all(), ...$status,
                ];
            }
            usort($rows, fn ($a, $b) => array_search($a['stage'], AssessmentRules::STAGES, true) <=> array_search($b['stage'], AssessmentRules::STAGES, true));

            return ['edition' => $edition->only(['id', 'year', 'name', 'status', 'is_active']), 'formula_version' => $edition->assessment_formula ?? 'legacy',
                'version' => $edition->assessment_version ?? 0, 'weights_saved' => $edition->assessment_weights_saved_at !== null,
                'can_edit_weights' => $admin && $edition->assessment_formula === AssessmentRules::FORMULA && $edition->status !== 'archived' && ! $edition->assessment_locked_at,
                'weights_locked_at' => $edition->assessment_locked_at?->toIso8601String(), 'server_time' => $now->toIso8601String(), 'stages' => $rows];
        });
    }

    public function weights(int $editionId, User $actor, array $payload): void
    {
        $this->admin($actor);
        $this->state->mutate($editionId, function ($edition, $stages) use ($editionId, $actor, $payload): void {
            $this->state->assertDirectEditable($edition);
            $this->state->assertVersion($edition->assessment_version, $payload['version'] ?? null);
            if ($edition->assessment_locked_at) {
                throw new HttpException(409, 'Bobot tahapan dan mode penilaian sudah terkunci.');
            }
            $input = $payload['stages'] ?? [];
            if (! is_array($input) || ! array_is_list($input) || count($input) !== 4) {
                $this->invalid('stages', 'Kirim tepat empat tahapan.');
            }
            $normalized = [];
            $total = 0;
            foreach ($input as $i => $row) {
                if (! is_array($row)) {
                    $this->invalid('stages', 'Format tahap tidak valid.');
                }
                $key = $row['stage'] ?? '';
                AssessmentRules::stage($key);
                if (isset($normalized[$key])) {
                    $this->invalid('stages', 'Tahap tidak boleh duplikat.');
                }
                $mode = $row['assessment_mode'] ?? null;
                if (! in_array($mode, ['numeric', 'notes'], true) || ($key !== 'Pre Camp' && $mode !== 'numeric')) {
                    $this->invalid('stages.'.$i.'.assessment_mode', 'Mode tahap tidak valid.');
                }
                $weight = $mode === 'notes' ? 0 : $this->math->units($row['stage_weight'] ?? null, 'stages.'.$i.'.stage_weight');
                if ($mode === 'notes' && isset($row['stage_weight']) && $this->math->units($row['stage_weight'], 'stage_weight') !== 0) {
                    $this->invalid('stage_weight', 'Mode catatan harus tanpa kontribusi.');
                }
                $stored = $stages->firstWhere('stage', $key);
                if (! $stored) {
                    throw new HttpException(409, 'Konfigurasi edisi belum diinisialisasi.');
                }
                if ($stored->locked_at && ($stored->assessment_mode !== $mode || (string) $stored->stage_weight !== $this->math->decimal($weight))) {
                    throw new HttpException(409, 'Tahap catatan yang telah dimulai tidak dapat diubah.');
                }
                $normalized[$key] = ['assessment_mode' => $mode, 'stage_weight' => $this->math->decimal($weight)];
                $total += $weight;
            }
            if ($total !== 10000) {
                $this->invalid('stages', 'Total bobot tahapan wajib tepat 100%.');
            }
            // Switching a scheduled notes stage to numeric cannot leave an invalid official schedule.
            foreach ($stages as $stage) {
                $next = $normalized[$stage->stage];
                if ($stage->start_at && $next['assessment_mode'] === 'numeric' && $stage->assessment_mode !== 'numeric') {
                    $stage->load(['criteria', 'assignments']);
                    if (! $stage->criteria_saved_at || ! $stage->assignments->contains('permission', 'official')) {
                        $this->invalid('stages', 'Lengkapi kriteria/roster angka sebelum mengganti mode tahap terjadwal.');
                    }
                }
            }
            $before = $stages->map(fn ($s) => $s->only(['stage', 'assessment_mode', 'stage_weight']))->all();
            foreach ($stages as $stage) {
                $stage->fill($normalized[$stage->stage])->forceFill(['config_version' => $stage->config_version + 1])->save();
            }
            $edition->assessment_version++;
            $edition->assessment_weights_saved_at = now('UTC');
            $edition->save();
            $this->audit($editionId, $actor, 'weights', null, $before, $normalized);
        });
    }

    public function criteria(int $editionId, string $key, User $actor, array $payload): void
    {
        $this->admin($actor);
        AssessmentRules::stage($key);
        $this->state->mutate($editionId, function ($edition, $stages) use ($editionId, $key, $actor, $payload): void {
            $stage = $stages->firstWhere('stage', $key);
            if (! $stage) {
                throw new HttpException(404, 'Tahap tidak ditemukan.');
            }
            $this->state->assertStageEditable($edition, $stage);
            $this->state->assertVersion($stage->config_version, $payload['version'] ?? null);
            if (! $edition->assessment_weights_saved_at || $stage->assessment_mode !== 'numeric') {
                $this->invalid('criteria', 'Simpan bobot tahapan angka terlebih dahulu.');
            }
            $items = $payload['criteria'] ?? [];
            if (! is_array($items) || ! array_is_list($items) || ! $items) {
                $this->invalid('criteria', 'Minimal satu kriteria diperlukan.');
            }
            $old = $stage->criteria()->get();
            $names = [];
            $keys = [];
            $rows = [];
            $total = 0;
            foreach ($items as $i => $item) {
                if (! is_array($item) || ! is_string($item['criterion_name'] ?? null)) {
                    $this->invalid('criteria.'.$i.'.criterion_name', 'Nama kriteria wajib diisi.');
                }
                $name = trim($item['criterion_name']);
                $lower = mb_strtolower($name);
                if ($name === '' || mb_strlen($name) > 255 || isset($names[$lower])) {
                    $this->invalid('criteria.'.$i.'.criterion_name', 'Nama wajib, unik dalam tahap, maksimal 255 karakter.');
                }
                $names[$lower] = true;
                $weight = $this->math->units($item['criterion_weight'] ?? null, 'criteria.'.$i.'.criterion_weight', 1);
                $total += $weight;
                $criterionKey = $item['criterion_key'] ?? null;
                if ($criterionKey !== null && (! is_string($criterionKey) || ! $old->contains('criterion_key', $criterionKey))) {
                    $this->invalid('criteria', 'Key kriteria bukan milik tahap ini.');
                }
                $criterionKey ??= 'c_'.Str::uuid();
                if (isset($keys[$criterionKey])) {
                    $this->invalid('criteria', 'Kriteria duplikat.');
                }$keys[$criterionKey] = true;
                $rows[] = ['criterion_key' => $criterionKey, 'criterion_name' => $name, 'criterion_weight' => $this->math->decimal($weight), 'sort_order' => $i];
            }
            if ($total !== 10000) {
                $this->invalid('criteria', 'Total bobot kriteria wajib tepat 100%.');
            }
            $stage->criteria()->whereNotIn('criterion_key', array_keys($keys))->delete();
            foreach ($rows as $row) {
                $stage->criteria()->updateOrCreate(['criterion_key' => $row['criterion_key']], $row);
            }
            $stage->criteria_saved_at = now('UTC');
            $stage->config_version++;
            $stage->save();
            $this->audit($editionId, $actor, 'criteria', $key, $old->toArray(), $rows);
        });
    }

    public function assignments(int $editionId, string $key, User $actor, array $payload): void
    {
        $this->admin($actor);
        AssessmentRules::stage($key);
        $this->state->mutate($editionId, function ($edition, $stages) use ($editionId, $key, $actor, $payload): void {
            $stage = $stages->firstWhere('stage', $key);
            if (! $stage) {
                throw new HttpException(404, 'Tahap tidak ditemukan.');
            }
            $this->state->assertStageEditable($edition, $stage);
            $this->state->assertVersion($stage->config_version, $payload['version'] ?? null);
            $items = $payload['assignments'] ?? null;
            if (! is_array($items) || ! array_is_list($items)) {
                $this->invalid('assignments', 'Daftar penugasan wajib dikirim.');
            }
            $ids = [];
            $rows = [];
            foreach ($items as $i => $item) {
                if (! is_array($item) || ! is_int($item['judge_user_id'] ?? null) || isset($ids[$item['judge_user_id']])) {
                    $this->invalid('assignments', 'Penilai tidak valid atau duplikat.');
                }
                $judge = User::query()->where('role', 'judge')->where('account_status', 'active')->find($item['judge_user_id']);
                $permission = $item['permission'] ?? null;
                if (! $judge || ! in_array($permission, ['official', 'notes'], true)) {
                    $this->invalid('assignments.'.$i, 'Penilai aktif dan izin yang sah diperlukan.');
                }
                if ($judge->judge_type === 'mentor' && $permission === 'official') {
                    $this->invalid('assignments.'.$i, 'Mentor hanya memberikan catatan.');
                }
                $ids[$judge->id] = true;
                $rows[] = ['judge_user_id' => $judge->id, 'permission' => $permission, 'judge_type_snapshot' => $judge->judge_type ?? 'judge'];
            }
            if ($stage->start_at && (! $rows || ($stage->assessment_mode === 'numeric' && ! in_array('official', array_column($rows, 'permission'), true)))) {
                $this->invalid('assignments', 'Tahap terjadwal harus memiliki roster yang siap.');
            }
            $before = $stage->assignments()->get()->toArray();
            $stage->assignments()->whereNotIn('judge_user_id', array_keys($ids))->delete();
            foreach ($rows as $row) {
                $stage->assignments()->updateOrCreate(['judge_user_id' => $row['judge_user_id']], $row);
            }
            $stage->config_version++;
            $stage->save();
            $this->audit($editionId, $actor, 'assignments', $key, $before, $rows);
        });
    }

    public function schedule(int $editionId, string $key, User $actor, array $payload): void
    {
        $this->admin($actor);
        AssessmentRules::stage($key);
        $this->state->mutate($editionId, function ($edition, $stages, $now) use ($editionId, $key, $actor, $payload): void {
            $stage = $stages->firstWhere('stage', $key);
            if (! $stage) {
                throw new HttpException(404, 'Tahap tidak ditemukan.');
            }
            $this->state->assertStageEditable($edition, $stage);
            $this->state->assertVersion($stage->config_version, $payload['version'] ?? null);
            $start = $this->date($payload['start_at'] ?? null, 'start_at');
            $end = $this->date($payload['end_at'] ?? null, 'end_at');
            if ($end->lessThanOrEqualTo($start)) {
                $this->invalid('end_at', 'Waktu akhir harus setelah waktu mulai.');
            }
            if (! $this->state->stageReady($edition, $stage)) {
                $this->invalid('schedule', 'Simpan bobot, kriteria dan roster valid sebelum menjadwalkan tahap resmi.');
            }
            $before = ['start_at' => $stage->start_at?->toIso8601String(), 'end_at' => $stage->end_at?->toIso8601String()];
            $stage->start_at = $start;
            $stage->end_at = $end;
            $stage->config_version++;
            if ($start->lessThanOrEqualTo($now)) {
                $stage->locked_at = $start;
                if ($stage->assessment_mode === 'numeric' && ! $edition->assessment_locked_at) {
                    $edition->assessment_locked_at = $now;
                    $edition->assessment_version++;
                    $edition->save();
                }
            }
            $stage->save();
            $this->audit($editionId, $actor, 'schedule', $key, $before, ['start_at' => $start->toIso8601String(), 'end_at' => $end->toIso8601String()]);
        });
    }

    private function date(mixed $value, string $field): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            $this->invalid($field, 'Kirim tanggal ISO dengan zona waktu WIB (+07:00) atau UTC.');
        }
        try {
            $date = CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            $this->invalid($field, 'Tanggal tidak valid.');
        }
        if (substr($date->setTimezone(CarbonImmutable::parse($value)->getTimezone())->format('Y-m-d\TH:i'), 0, 16) !== substr($value, 0, 16)) {
            $this->invalid($field, 'Tanggal kalender tidak valid.');
        }

        return $date;
    }

    private function admin(User $actor): void
    {
        if (! in_array($actor->role, ['admin', 'super_admin'], true)) {
            throw new HttpException(403, 'Hanya admin yang dapat mengatur penilaian.');
        }
    }

    private function invalid(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function audit(int $editionId,User $actor,string $action,?string $stage,array $before,array $after): void
    {
        DB::table('assessment_config_audits')->insert(['edition_id' => $editionId, 'actor_user_id' => $actor->id, 'action' => $action, 'stage' => $stage, 'before' => json_encode($before,JSON_THROW_ON_ERROR), 'after' => json_encode($after,JSON_THROW_ON_ERROR), 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }
}
