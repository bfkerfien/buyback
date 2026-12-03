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
}
