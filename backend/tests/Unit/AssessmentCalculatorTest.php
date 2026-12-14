<?php

namespace Tests\Unit;

use App\Services\Assessment\AssessmentCalculator;
use Brick\Math\BigRational;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AssessmentCalculatorTest extends TestCase
{
    public function test_direct_score_and_zero_boundaries(): void
    {
        $math = new AssessmentCalculator;
        $criteria = [];
        foreach ([20, 25, 20, 15, 20] as $i => $weight) {
            $criteria[] = ['criterion_key' => 'c'.$i, 'criterion_weight' => $weight];
        }
        $this->assertSame('90.00', $math->score($criteria, ['c0' => 18, 'c1' => 23, 'c2' => 17, 'c3' => 13, 'c4' => 19])['total']);
        $this->assertSame('0.00', $math->score($criteria, array_fill_keys(array_column($criteria, 'criterion_key'), 0))['total']);
        $this->assertSame('100.00', $math->score($criteria, ['c0' => 20, 'c1' => 25, 'c2' => 20, 'c3' => 15, 'c4' => 20])['total']);
    }

    public static function invalidDecimals(): array
    {
        return array_map(fn ($value) => [$value], ['', null, true, [], 'abc', '1e2', '1.001', -1, 100.01, INF, NAN]);
    }

    #[DataProvider('invalidDecimals')]
    public function test_invalid_input_is_rejected_without_clamping(mixed $value): void
    {
        $this->expectException(ValidationException::class);
        (new AssessmentCalculator)->units($value);
    }

    public function test_missing_or_foreign_key_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new AssessmentCalculator)->score([['criterion_key' => 'known', 'criterion_weight' => 100]], ['foreign' => 90]);
    }

    public function test_criterion_score_above_its_weight_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new AssessmentCalculator)->score([['criterion_key' => 'a', 'criterion_weight' => 20], ['criterion_key' => 'b', 'criterion_weight' => 80]], ['a' => 20.01, 'b' => 0]);
    }

    public function test_required_roster_is_not_reduced_and_unrelated_judge_is_ignored(): void
    {
        $math = new AssessmentCalculator;
        $partial = $math->stageResult([1, 2, 3], [1 => 90, 2 => 85, 999 => 100]);
        $this->assertSame(3, $partial['required']);
        $this->assertSame(2, $partial['submitted']);
        $this->assertSame([3], $partial['missing_judge_ids']);
        $this->assertNull($partial['average']);
        $this->assertFalse($math->stageResult([], [])['complete']);
        $this->assertSame('0.00', $math->display($math->stageResult([1], [1 => 0])['average']));
    }

    public function test_averages_remain_exact_until_presentation_and_adjustment_is_separate(): void
    {
        $math = new AssessmentCalculator;
        $average = $math->stageResult([1, 2, 3], [1 => 90, 2 => 85, 3 => 88])['average'];
        $this->assertSame(0, $average->compareTo(BigRational::of('263/3')));
        $this->assertSame('87.67', $math->display($average));
        $result = $math->finalResult([
            ['weight' => 0, 'average' => null], ['weight' => 20, 'average' => BigRational::of(85)],
            ['weight' => 30, 'average' => BigRational::of(90)], ['weight' => 50, 'average' => BigRational::of(88)],
        ], 2);
        $this->assertSame('88.00', $math->display($result['base']));
        $this->assertSame('90.00', $math->display($result['adjusted']));
        $this->assertSame('1.01', $math->display(BigRational::of('1.005')));
        $this->assertSame('-1.01', $math->display(BigRational::of('-1.005')));
        $this->assertNull($math->finalResult([['weight' => 100, 'average' => null]])['base']);
    }
}
