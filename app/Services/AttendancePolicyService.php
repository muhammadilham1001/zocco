<?php

namespace App\Services;

class AttendancePolicyService
{
    /**
     * @return array{penalty: int, warning: ?int, make_up_minutes: int}
     */
    public function evaluateLateMinutes(int $lateMinutes, bool $exceptionConfirmed = false): array
    {
        if ($lateMinutes <= 0) {
            return ['penalty' => 0, 'warning' => null, 'make_up_minutes' => 0];
        }

        if ($exceptionConfirmed) {
            return ['penalty' => 0, 'warning' => null, 'make_up_minutes' => $lateMinutes];
        }

        return [
            'penalty' => 0,
            'warning' => $lateMinutes > 30 ? 1 : null,
            'make_up_minutes' => 0,
        ];
    }

    /**
     * @param  array<int, int>  $monthlyLateMinutes
     * @return array{
     *     penalty: int,
     *     warning: ?int,
     *     late_count: int,
     *     under_ten_count: int,
     *     ten_to_thirty_count: int,
     *     over_thirty_count: int
     * }
     */
    public function evaluateMonth(array $monthlyLateMinutes, int $fingerViolations, bool $hasAlpha = false): array
    {
        $underTen = 0;
        $tenToThirty = 0;
        $overThirty = 0;
        foreach ($monthlyLateMinutes as $minutes) {
            if ($minutes <= 0) {
                continue;
            }
            if ($minutes < 10) {
                $underTen++;
            } elseif ($minutes <= 30) {
                $tenToThirty++;
            } else {
                $overThirty++;
            }
        }

        $penalty = max(0, $underTen - 3) * 10_000 + $tenToThirty * 20_000;
        $warning = $overThirty >= 2
            ? 2
            : ($hasAlpha || $overThirty === 1 || $tenToThirty > 3 || $underTen > 10 || $fingerViolations > 3
                ? 1
                : null);

        return [
            'penalty' => $penalty,
            'warning' => $warning,
            'late_count' => $underTen + $tenToThirty + $overThirty,
            'under_ten_count' => $underTen,
            'ten_to_thirty_count' => $tenToThirty,
            'over_thirty_count' => $overThirty,
        ];
    }

    public function hourlyOvertimeRate(int $dailySalary): int
    {
        return (int) floor($dailySalary / 8);
    }

    public function keyholderLateMinutes(string $firstPunch): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($firstPunch, 0, 5)));
        $lateMinutes = $hours * 60 + $minutes - (6 * 60 + 45);

        return max(0, $lateMinutes);
    }
}
