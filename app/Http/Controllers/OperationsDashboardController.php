<?php

namespace App\Http\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OperationsDashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $role = $request->user()->role;
        $dashboardData = match ($role) {
            User::ROLE_SUPERVISOR => $this->supervisorAttendance($request, $request->user()),
            User::ROLE_MANAGER => [
                ...$this->managerBeanSales(),
                ...$this->managerOperationsSummary($request->user()),
            ],
            default => [],
        };

        [$title, $description] = match ($role) {
            User::ROLE_LEADER => [
                'Dashboard Leader',
                'Kelola tim dan operasional divisi Anda.',
            ],
            User::ROLE_SUPERVISOR => [
                'Dashboard Supervisor',
                'Pantau presensi, payroll, dan laporan operasional.',
            ],
            User::ROLE_MANAGER => [
                'Dashboard Manager',
                'Ringkasan Operasional Multi-Outlet: pantau jadwal lintas outlet dan aktivitas operasional.',
            ],
            default => abort(403),
        };
        $menu = config("operations.navigation.{$role}", []);

        return view('operations.dashboard', [
            'role' => $role,
            'title' => $title,
            'description' => $description,
            'menu' => $menu,
            ...$dashboardData,
        ]);
    }

    /**
     * @return array{
     *     attendanceMonth: string,
     *     dashboardMonth: string,
     *     attendanceSummary: array{labels: array<int, string>, values: array<int, int>},
     *     attendanceTrend: array{labels: array<int, string>, punctual: array<int, int>, late: array<int, int>, incomplete: array<int, int>},
     *     reservationYear: int,
     *     reservationLabels: array<int, string>,
     *     reservationCounts: array<int, int>
     * }
     */
    private function supervisorAttendance(Request $request, User $user): array
    {
        $validated = $request->validate([
            'dashboard_month' => ['nullable', 'regex:/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/'],
        ]);
        $monthStart = isset($validated['dashboard_month'])
            ? Carbon::createFromFormat('!Y-m', $validated['dashboard_month'])->startOfMonth()
            : now()->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $outletIds = DB::table('spv_outlet_assignments')
            ->where('user_id', $user->id)
            ->pluck('outlet_id')
            ->all();
        $logs = DB::table('attendance_logs')
            ->join('employees', 'employees.id', '=', 'attendance_logs.employee_id')
            ->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->whereIn('employees.outlet_id', $outletIds)
            ->where(function ($query) {
                $query->whereIn('employees.position', ['crew', 'leader'])
                    ->orWhereNull('employees.position')
                    ->orWhere('employees.position', 'like', 'Leader %');
            })
            ->where(function ($query) {
                $query->whereNull('employees.position')
                    ->orWhereNotIn('employees.position', ['spv', 'manager', 'purchasing', 'roastery']);
            })
            ->where(function ($query) {
                $query->whereNull('users.role')
                    ->orWhereNotIn('users.role', [User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN]);
            })
            ->whereBetween('attendance_logs.work_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->get([
                'attendance_logs.work_date',
                'attendance_logs.absence_status',
                'attendance_logs.late_minutes',
            ]);

        $labels = ['Tepat waktu', 'Telat', 'Finger tidak lengkap'];
        $summary = array_fill_keys($labels, 0);
        $trend = [];
        for ($date = $monthStart->copy(); $date->lessThanOrEqualTo($monthEnd); $date->addDay()) {
            $trend[$date->toDateString()] = array_fill_keys($labels, 0);
        }

        foreach ($logs as $log) {
            $category = $this->attendanceCategory($log->absence_status, (int) $log->late_minutes);
            $workDate = Carbon::parse($log->work_date)->toDateString();
            $summary[$category]++;
            if (isset($trend[$workDate])) {
                $trend[$workDate][$category]++;
            }
        }

        $reservationMonthExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', reservation_date) AS INTEGER)"
            : 'MONTH(reservation_date)';
        $reservationsByMonth = DB::table('reservations')
            ->whereIn('outlet_id', $outletIds)
            ->whereBetween('reservation_date', [
                $monthStart->copy()->startOfYear()->toDateString(),
                $monthStart->copy()->endOfYear()->toDateString(),
            ])
            ->selectRaw("{$reservationMonthExpression} as reservation_month, COUNT(*) as reservation_count")
            ->groupByRaw($reservationMonthExpression)
            ->pluck('reservation_count', 'reservation_month');
        $reservationCounts = array_fill(0, 12, 0);
        foreach ($reservationsByMonth as $month => $count) {
            $reservationCounts[(int) $month - 1] = (int) $count;
        }

        return [
            'attendanceMonth' => $monthStart->copy()->locale('id')->translatedFormat('F Y'),
            'dashboardMonth' => $monthStart->format('Y-m'),
            'attendanceSummary' => [
                'labels' => $labels,
                'values' => array_values($summary),
            ],
            'attendanceTrend' => [
                'labels' => array_map(
                    fn (string $date) => Carbon::parse($date)->locale('id')->translatedFormat('d M'),
                    array_keys($trend),
                ),
                'punctual' => array_column($trend, 'Tepat waktu'),
                'late' => array_column($trend, 'Telat'),
                'incomplete' => array_column($trend, 'Finger tidak lengkap'),
            ],
            'reservationYear' => $monthStart->year,
            'reservationLabels' => [
                'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
                'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
            ],
            'reservationCounts' => $reservationCounts,
        ];
    }

    private function attendanceCategory(string $absenceStatus, int $lateMinutes): string
    {
        if ($absenceStatus === 'forgot_finger') {
            return 'Finger tidak lengkap';
        }

        return $lateMinutes > 0 ? 'Telat' : 'Tepat waktu';
    }

    /**
     * @return array{
     *     salesPeriod: string,
     *     beanSalesTrend: array{labels: array<int, string>, values: array<int, int|float>},
     *     topBeans: array{labels: array<int, string>, quantities: array<int, int>}
     * }
     */
    private function managerBeanSales(): array
    {
        $periodStart = now()->startOfMonth()->subMonths(5);
        $periodEnd = now()->endOfMonth();
        $paidStatuses = ['paid', 'processing', 'shipped', 'completed'];
        $driver = DB::connection()->getDriverName();
        $monthExpression = $driver === 'sqlite'
            ? "strftime('%Y-%m', orders.paid_at)"
            : "DATE_FORMAT(orders.paid_at, '%Y-%m')";
        $monthlyRevenue = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_type', 'bean')
            ->whereIn('orders.status', $paidStatuses)
            ->whereBetween('orders.paid_at', [$periodStart, $periodEnd])
            ->selectRaw("{$monthExpression} as sales_month, SUM(order_items.subtotal) as revenue")
            ->groupByRaw($monthExpression)
            ->pluck('revenue', 'sales_month');

        $labels = [];
        $values = [];
        for ($month = $periodStart->copy(); $month->lessThanOrEqualTo($periodEnd); $month->addMonth()) {
            $key = $month->format('Y-m');
            $labels[] = $month->copy()->locale('id')->translatedFormat('M Y');
            $values[] = (float) ($monthlyRevenue[$key] ?? 0);
        }

        $topBeans = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_type', 'bean')
            ->whereIn('orders.status', $paidStatuses)
            ->whereBetween('orders.paid_at', [$periodStart, $periodEnd])
            ->groupBy('order_items.product_name')
            ->orderByDesc(DB::raw('SUM(order_items.quantity)'))
            ->limit(5)
            ->get([
                'order_items.product_name',
                DB::raw('SUM(order_items.quantity) as quantity'),
            ]);

        return [
            'salesPeriod' => $periodStart->copy()->locale('id')->translatedFormat('M Y').' – '.$periodEnd->copy()->locale('id')->translatedFormat('M Y'),
            'beanSalesTrend' => [
                'labels' => $labels,
                'values' => $values,
            ],
            'topBeans' => [
                'labels' => $topBeans->pluck('product_name')->all(),
                'quantities' => $topBeans->map(fn ($bean) => (int) $bean->quantity)->all(),
            ],
        ];
    }

    /**
     * @return array{
     *     attendanceMonth: string,
     *     managerAttendanceSummary: array{labels: array<int, string>, values: array<int, int>},
     *     managerAttendanceTrend: array{labels: array<int, string>, punctual: array<int, int>, late: array<int, int>, incomplete: array<int, int>},
     *     supervisorPerformance: array<int, object>,
     *     outletShiftSummary: array<int, object>,
     *     recentActivities: array<int, object>
     * }
     */
    private function managerOperationsSummary(User $manager): array
    {
        $today = now()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $trendStart = $today->copy()->subDays(13);
        $labels = ['Tepat waktu', 'Telat', 'Finger tidak lengkap'];
        $summary = array_fill_keys($labels, 0);
        $trend = [];
        for ($date = $trendStart->copy(); $date->lessThanOrEqualTo($today); $date->addDay()) {
            $trend[$date->toDateString()] = array_fill_keys($labels, 0);
        }

        $attendanceLogs = DB::table('attendance_logs')
            ->join('employees', 'employees.id', '=', 'attendance_logs.employee_id')
            ->leftJoin('outlets', 'outlets.id', '=', 'employees.outlet_id')
            ->whereBetween('attendance_logs.work_date', [
                $monthStart->lessThan($trendStart) ? $monthStart->toDateString() : $trendStart->toDateString(),
                $today->toDateString(),
            ])
            ->get([
                'attendance_logs.work_date',
                'attendance_logs.absence_status',
                'attendance_logs.late_minutes',
                'employees.outlet_id',
                'outlets.name as outlet_name',
            ]);
        $outletAttendance = DB::table('outlets')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->mapWithKeys(fn ($outlet) => [
                $outlet->id => (object) [
                    'name' => $outlet->name,
                    'total' => 0,
                    'late' => 0,
                    'incomplete' => 0,
                ],
            ]);

        foreach ($attendanceLogs as $log) {
            $category = $this->attendanceCategory($log->absence_status, (int) $log->late_minutes);
            $workDate = Carbon::parse($log->work_date)->toDateString();
            if ($workDate >= $monthStart->toDateString()) {
                $summary[$category]++;
                if ($outletAttendance->has($log->outlet_id)) {
                    $outlet = $outletAttendance->get($log->outlet_id);
                    $outlet->total++;
                    $outlet->late += $category === 'Telat' ? 1 : 0;
                    $outlet->incomplete += $category === 'Finger tidak lengkap' ? 1 : 0;
                }
            }
            if (isset($trend[$workDate])) {
                $trend[$workDate][$category]++;
            }
        }

        $supervisors = User::query()
            ->where('role', User::ROLE_SUPERVISOR)
            ->orderBy('name')
            ->get(['id', 'name']);
        $supervisorSchedules = DB::table('spv_schedules')
            ->whereIn('user_id', $supervisors->pluck('id'))
            ->whereBetween('work_date', [$monthStart->toDateString(), $today->toDateString()])
            ->get(['user_id', 'daily_activity']);
        $schedulesBySupervisor = $supervisorSchedules->groupBy('user_id');
        $supervisorPerformance = $supervisors->map(function (User $supervisor) use ($schedulesBySupervisor) {
            $schedules = $schedulesBySupervisor->get($supervisor->id, collect());
            $scheduledDays = $schedules->count();
            $activityDays = $schedules->filter(
                fn ($schedule) => trim((string) $schedule->daily_activity) !== '',
            )->count();

            return (object) [
                'name' => $supervisor->name,
                'scheduled_days' => $scheduledDays,
                'activity_days' => $activityDays,
                'activity_rate' => $scheduledDays > 0 ? (int) round($activityDays / $scheduledDays * 100) : 0,
            ];
        });

        $scheduledUsers = User::query()
            ->where(function ($query) use ($manager) {
                $query->where('role', User::ROLE_SUPERVISOR)
                    ->orWhere('id', $manager->id);
            })
            ->pluck('id');
        $scheduledRows = DB::table('spv_schedules')
            ->join('users', 'users.id', '=', 'spv_schedules.user_id')
            ->whereIn('spv_schedules.user_id', $scheduledUsers)
            ->whereBetween('spv_schedules.work_date', [$monthStart->toDateString(), $today->toDateString()])
            ->orderByDesc('spv_schedules.work_date')
            ->limit(20)
            ->get([
                'spv_schedules.work_date',
                'spv_schedules.daily_activity',
                'users.name as person_name',
            ]);
        $shiftPeriodEnd = $monthStart->copy()->endOfMonth()->toDateString();
        $scheduleIds = DB::table('spv_schedules')
            ->whereIn('user_id', $scheduledUsers)
            ->whereBetween('work_date', [$monthStart->toDateString(), $shiftPeriodEnd])
            ->pluck('id');
        $shiftCounts = DB::table('spv_schedule_shifts')
            ->join('spv_schedules', 'spv_schedules.id', '=', 'spv_schedule_shifts.schedule_id')
            ->whereIn('spv_schedule_shifts.schedule_id', $scheduleIds)
            ->where('spv_schedule_shifts.is_off', false)
            ->select('spv_schedule_shifts.outlet_id')
            ->selectRaw('COUNT(*) as shift_count')
            ->groupBy('spv_schedule_shifts.outlet_id')
            ->pluck('shift_count', 'outlet_id');
        $staffShiftCounts = DB::table('staff_schedules')
            ->join('employees', 'employees.id', '=', 'staff_schedules.employee_id')
            ->whereBetween('staff_schedules.work_date', [$monthStart->toDateString(), $shiftPeriodEnd])
            ->where('staff_schedules.approval_status', 'approved')
            ->select('employees.outlet_id')
            ->selectRaw('COUNT(*) as shift_count')
            ->groupBy('employees.outlet_id')
            ->pluck('shift_count', 'outlet_id');
        $outletShiftSummary = DB::table('outlets')
            ->orderBy('outlets.name')
            ->get(['outlets.id', 'outlets.name'])
            ->map(fn ($outlet) => (object) [
                'name' => $outlet->name,
                'shift_count' => (int) ($shiftCounts[$outlet->id] ?? 0),
                'staff_shift_count' => (int) ($staffShiftCounts[$outlet->id] ?? 0),
            ]);

        return [
            'attendanceMonth' => $monthStart->copy()->locale('id')->translatedFormat('F Y'),
            'managerAttendanceByOutlet' => $outletAttendance->values(),
            'managerAttendanceSummary' => [
                'labels' => $labels,
                'values' => array_values($summary),
            ],
            'managerAttendanceTrend' => [
                'labels' => array_map(
                    fn (string $date) => Carbon::parse($date)->locale('id')->translatedFormat('d M'),
                    array_keys($trend),
                ),
                'punctual' => array_column($trend, 'Tepat waktu'),
                'late' => array_column($trend, 'Telat'),
                'incomplete' => array_column($trend, 'Finger tidak lengkap'),
            ],
            'supervisorPerformance' => $supervisorPerformance,
            'outletShiftSummary' => $outletShiftSummary,
            'recentActivities' => $scheduledRows,
        ];
    }
}
