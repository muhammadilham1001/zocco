<?php

namespace Tests\Unit;

use App\Services\AttendancePolicyService;
use PHPUnit\Framework\TestCase;

class AttendancePolicyServiceTest extends TestCase
{
    public function test_it_applies_lateness_tiers_and_sp1_thresholds(): void
    {
        $policy = new AttendancePolicyService;

        self::assertSame(
            [
                'penalty' => 0,
                'warning' => null,
                'late_count' => 2,
                'under_ten_count' => 2,
                'ten_to_thirty_count' => 0,
                'over_thirty_count' => 0,
            ],
            $policy->evaluateMonth([5, 4], 0),
        );
        self::assertSame(0, $policy->evaluateMonth([5, 5, 5], 0)['penalty']);
        self::assertSame(10_000, $policy->evaluateMonth([5, 5, 5, 5], 0)['penalty']);
        self::assertSame(20_000, $policy->evaluateMonth([10], 0)['penalty']);
        self::assertSame(40_000, $policy->evaluateMonth([10, 30], 0)['penalty']);
        self::assertSame(1, $policy->evaluateMonth([10, 11, 12, 30], 0)['warning']);
        self::assertSame(1, $policy->evaluateMonth([31], 0)['warning']);
        self::assertSame(2, $policy->evaluateMonth([31, 45], 0)['warning']);
        self::assertNull($policy->evaluateMonth([], 3)['warning']);
        self::assertSame(1, $policy->evaluateMonth([], 4)['warning']);
        self::assertSame(1, $policy->evaluateMonth([], 0, true)['warning']);
        self::assertNull($policy->evaluateMonth(array_fill(0, 10, 9), 0)['warning']);
        self::assertSame(1, $policy->evaluateMonth(array_fill(0, 11, 9), 0)['warning']);
        self::assertSame(80_000, $policy->evaluateMonth([10, 10, 10, 10], 0)['penalty']);
    }

    public function test_confirmed_exceptions_waive_penalties_and_require_make_up_time(): void
    {
        $result = (new AttendancePolicyService)->evaluateLateMinutes(18, true);

        self::assertSame(['penalty' => 0, 'warning' => null, 'make_up_minutes' => 18], $result);
    }

    public function test_overtime_hourly_rate_is_one_eighth_of_daily_salary(): void
    {
        $policy = new AttendancePolicyService;

        self::assertSame(7_500, $policy->hourlyOvertimeRate(60_000));
        self::assertSame(10_000, $policy->hourlyOvertimeRate(80_000));
    }

    public function test_keyholder_tolerance_ends_at_0645(): void
    {
        $policy = new AttendancePolicyService;

        self::assertSame(0, $policy->keyholderLateMinutes('06:43'));
        self::assertSame(0, $policy->keyholderLateMinutes('06:45:00'));
        self::assertSame(1, $policy->keyholderLateMinutes('06:46'));
    }
}
