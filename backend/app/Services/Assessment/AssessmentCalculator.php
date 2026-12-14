<?php

namespace App\Services\Assessment;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

final class AssessmentCalculator
{
    /** Validate decimal input before converting to hundredths; never clamp or coerce empty to zero. */
    public function units(mixed $value, string $field = 'value', int $minimum = 0, int $maximum = 10000): int
    {
        if ((! is_string($value) && ! is_int($value) && ! is_float($value)) || (is_float($value) && ! is_finite($value))) {
            throw ValidationException::withMessages([$field => 'Isi angka dengan maksimal dua desimal.']);
        }
        $text = trim((string) $value);
        if (! preg_match('/^-?(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?$/D', $text)) {
            throw ValidationException::withMessages([$field => 'Isi angka dengan maksimal dua desimal.']);
        }
        $units = BigRational::of($text)->multipliedBy(100)->toInt();
        if ($units < $minimum || $units > $maximum) {
            throw ValidationException::withMessages([$field => 'Nilai harus antara '.$this->decimal($minimum).' dan '.$this->decimal($maximum).'.']);
        }

        return $units;
    }

    public function decimal(int $units): string
    {
        return (string) BigRational::of($units)->dividedBy(100)->toScale(2, RoundingMode::HalfUp);
    }

    public function display(BigRational $score): string
    {
        return (string) $score->toScale(2, RoundingMode::HalfUp);
    }

    /** @return array{total:string, values:array<string,string>} */
    public function score(array $criteria, array $scores): array
    {
        $keys = array_column($criteria, 'criterion_key');
        if (! $keys || count($keys) !== count(array_unique($keys)) || count($scores) !== count($keys)
            || array_diff(array_keys($scores), $keys) || array_diff($keys, array_keys($scores))) {
            throw ValidationException::withMessages(['score' => 'Isi seluruh kriteria tepat satu kali, tanpa kriteria asing.']);
        }
        $sum = 0;
        $weights = 0;
        $values = [];
        foreach ($criteria as $criterion) {
            $key = $criterion['criterion_key'];
            $maximum = $this->units($criterion['criterion_weight'], 'criteria', 1);
            $weights += $maximum;
            $value = $this->units($scores[$key], 'score.'.$key, 0, $maximum);
            $sum += $value;
            $values[$key] = $this->decimal($value);
        }
        if ($weights !== 10000) {
            throw ValidationException::withMessages(['criteria' => 'Konfigurasi kriteria belum valid.']);
        }

        return ['total' => $this->decimal($sum), 'values' => $values];
    }

    /** Returns no final average until every required official has submitted; unrelated scores are ignored. */
    public function stageResult(array $requiredJudgeIds, array $totalsByJudge): array
    {
        $required = array_values(array_unique($requiredJudgeIds));
        $submitted = array_values(array_filter($required, fn ($id) => array_key_exists($id, $totalsByJudge) && $totalsByJudge[$id] !== null));
        $missing = array_values(array_diff($required, $submitted));
        $complete = count($required) > 0 && ! $missing;
        $sum = BigRational::of(0);
        foreach ($submitted as $id) {
            $sum = $sum->plus($this->decimal($this->units($totalsByJudge[$id], 'total_score')));
        }

        return [
            'required' => count($required), 'submitted' => count($submitted), 'missing_judge_ids' => $missing,
            'complete' => $complete, 'average' => $complete ? $sum->dividedBy(count($required)) : null,
        ];
    }

    /** $stages contains exact BigRational averages, including null for incomplete stages. */
    public function finalResult(array $stages, mixed $adjustment = 0): array
    {
        $sum = BigRational::of(0);
        $weights = 0;
        $complete = true;
        foreach ($stages as $stage) {
            $weight = $this->units($stage['weight'], 'stage_weight');
            $weights += $weight;
            if ($weight === 0) {
                continue;
            }
            if (! ($stage['average'] instanceof BigRational)) {
                $complete = false;

                continue;
            }
            $sum = $sum->plus($stage['average']->multipliedBy($weight)->dividedBy(10000));
        }
        $delta = BigRational::of($this->decimal($this->units($adjustment, 'adjustment', -10000, 10000)));
        $complete = $complete && $weights === 10000;

        return ['complete' => $complete, 'base' => $complete ? $sum : null, 'adjustment' => $delta, 'adjusted' => $complete ? $sum->plus($delta) : null];
    }
}
