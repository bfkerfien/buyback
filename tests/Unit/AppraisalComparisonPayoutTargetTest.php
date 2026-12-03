<?php

namespace Tests\Unit;

use App\Http\Controllers\AppraisalComparisonController;
use ReflectionMethod;
use Tests\TestCase;

class AppraisalComparisonPayoutTargetTest extends TestCase
{
    public function test_holo_target_rounds_up_to_preserve_a_minimum_advantage(): void
    {
        $method = new ReflectionMethod(AppraisalComparisonController::class, 'targetPayoutPercent');
        $method->setAccessible(true);

        $percent = $method->invoke(new AppraisalComparisonController(), 90.123, [
            'line_value' => 100,
            'quantity' => 1,
        ], true);

        $this->assertSame(90.13, $percent);
    }

    public function test_marketbaiters_target_rounds_down_to_keep_buyback_at_least_one_percent_below(): void
    {
        $method = new ReflectionMethod(AppraisalComparisonController::class, 'targetPayoutPercent');
        $method->setAccessible(true);

        $percent = $method->invoke(new AppraisalComparisonController(), 90.123, [
            'line_value' => 100,
            'quantity' => 1,
        ], false);

        $this->assertSame(90.12, $percent);
    }

    public function test_marketbaiters_within_one_percent_uses_the_fee_buffer_status(): void
    {
        $method = new ReflectionMethod(AppraisalComparisonController::class, 'marketBaitersComparisonStatus');
        $method->setAccessible(true);

        $status = $method->invoke(new AppraisalComparisonController(), -0.99, -0.99);

        $this->assertSame('within_one_percent', $status);
    }

    public function test_marketbaiters_at_exactly_one_percent_below_stays_within_the_fee_buffer(): void
    {
        $method = new ReflectionMethod(AppraisalComparisonController::class, 'marketBaitersComparisonStatus');
        $method->setAccessible(true);

        $status = $method->invoke(new AppraisalComparisonController(), -1.0, -1.0);

        $this->assertSame('within_one_percent', $status);
    }

    public function test_marketbaiters_more_than_one_percent_above_uses_competitor_status(): void
    {
        $method = new ReflectionMethod(AppraisalComparisonController::class, 'marketBaitersComparisonStatus');
        $method->setAccessible(true);

        $status = $method->invoke(new AppraisalComparisonController(), -1.01, -1.01);

        $this->assertSame('competitor_higher', $status);
    }
}
