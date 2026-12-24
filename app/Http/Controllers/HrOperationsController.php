<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use App\Services\AttendancePolicyService;
use App\Services\EmailNotificationService;
use App\Services\FingerprintFileParser;
use App\Services\KpiImportService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class HrOperationsController extends Controller
{
    private const MODULE_ROLES = [
        'employees' => [User::ROLE_LEADER, User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN],
        'staff-shifts' => [User::ROLE_MANAGER],
        'schedules' => [User::ROLE_LEADER, User::ROLE_ADMIN],
        'leave' => [User::ROLE_USER, User::ROLE_LEADER, User::ROLE_ADMIN],
        'maintenance' => [User::ROLE_LEADER, User::ROLE_ADMIN],
        'briefings' => [User::ROLE_LEADER, User::ROLE_ADMIN],
        'spv-schedule' => [User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN],
        'spv-assignments' => [User::ROLE_MANAGER, User::ROLE_ADMIN],
        'attendance' => [User::ROLE_LEADER, User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN],
        'approvals' => [User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN],
        'warnings' => [User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN],
        'payroll' => [User::ROLE_SUPERVISOR, User::ROLE_ADMIN],
        'payroll-bonuses' => [User::ROLE_MANAGER, User::ROLE_ADMIN],
    ];

    public function index(Request $request, AttendancePolicyService $policy, string $module): View
    {
        $this->authorizeModule($request, $module);
        $period = $request->validate([
            'month' => 'sometimes|integer|between:1,12',
            'year' => 'sometimes|integer|between:2020,2100',
            'week' => 'sometimes|integer|between:1,6',
            'outlet_id' => 'sometimes|nullable|string|exists:outlets,id',
            'import_outlet_id' => [
                'sometimes',
                'nullable',
                'string',
                'exists:outlets,id',
                Rule::in($this->scheduleOutletIds($request->user())),
            ],
            'staff_filter' => ['sometimes', Rule::in(['all', 'contract'])],
            'employee_search' => 'sometimes|nullable|string|max:100',
            'employee_filter_outlet' => 'sometimes|nullable|string|exists:outlets,id',
            'employee_filter_division' => 'sometimes|nullable|uuid|exists:divisions,id',
            'employee_filter_position' => 'sometimes|nullable|string|max:120',
            'employee_filter_status' => ['sometimes', 'nullable', Rule::in(Employee::STATUSES)],
            'payroll_status' => ['sometimes', Rule::in(['all', 'unpaid', 'draft', 'approved', 'paid'])],
            'employment_status' => ['sometimes', Rule::in(['all', Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT, Employee::STATUS_RESIGNED])],
            'payroll_search' => 'sometimes|nullable|string|max:100',
            'date_from' => 'sometimes|nullable|date_format:Y-m-d',
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'attendance_status' => ['sometimes', 'nullable', Rule::in(['present', 'forgot_finger', 'late'])],
            'attendance_search' => 'sometimes|nullable|string|max:100',
            'attendance_outlet_id' => 'sometimes|nullable|string|exists:outlets,id',
            'approval_date_from' => 'sometimes|nullable|date_format:Y-m-d',
            'approval_date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:approval_date_from'],
            'approval_outlet_id' => 'sometimes|nullable|string|exists:outlets,id',
            'approval_division_id' => 'sometimes|nullable|uuid|exists:divisions,id',
            'approval_status' => ['sometimes', Rule::in(['all', 'pending', 'approved', 'rejected'])],
            'approval_search' => 'sometimes|nullable|string|max:100',
            'warning_search' => 'sometimes|nullable|string|max:100',
            'warning_level' => ['sometimes', Rule::in(['all', '1', '2', '3'])],
            'warning_status' => ['sometimes', Rule::in(['all', 'pending', 'active', 'expired', 'rejected', 'revoked'])],
            'warning_date_from' => 'sometimes|nullable|date_format:Y-m-d',
            'warning_date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:warning_date_from'],
        ]);
        $latestAttendanceImport = $module === 'attendance'
            ? DB::table('attendance_imports')
                ->when(
                    $request->user()->role === User::ROLE_SUPERVISOR,
                    fn ($query) => $query
                        ->where('uploaded_by', $request->user()->id)
                        ->whereIn('outlet_id', $this->scheduleOutletIds($request->user())),
                )
                ->orderByDesc('created_at')->first()
            : null;
        $month = (int) ($period['month'] ?? $latestAttendanceImport?->period_month ?? now()->month);
        $year = (int) ($period['year'] ?? $latestAttendanceImport?->period_year ?? now()->year);
        $monthStartDate = Carbon::create($year, $month, 1)->toDateString();
        $monthEndDate = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $scheduleWeek = 1;
        $scheduleWeekCount = 0;
        if ($module === 'schedules') {
            $scheduleMonthStart = Carbon::create($year, $month, 1);
            $scheduleWeekCount = (int) ceil((
                $scheduleMonthStart->dayOfWeekIso - 1 + $scheduleMonthStart->daysInMonth
            ) / 7);
            $scheduleWeek = min((int) ($period['week'] ?? 1), $scheduleWeekCount);
        }
        $payrollOutletIds = $request->user()->role === User::ROLE_SUPERVISOR
            ? $this->scheduleOutletIds($request->user())
            : null;
        if ($module === 'payroll') {
            $this->ensurePayrollDraftsForPeriod($request->user()->id, $month, $year, $policy, $payrollOutletIds);
        }
        $employeeQuery = $this->employeesFor($request->user());
        $employees = (clone $employeeQuery)
            ->when($module === 'schedules', fn ($query) => $query->where('employment_status', '!=', Employee::STATUS_RESIGNED))
            ->with(['outlet', 'division', 'user'])->orderBy('full_name')->get();
        $employeeFilters = [
            'search' => trim($period['employee_search'] ?? ''),
            'outlet_id' => $period['employee_filter_outlet'] ?? '',
            'division_id' => $period['employee_filter_division'] ?? '',
            'position' => $period['employee_filter_position'] ?? '',
            'status' => $period['employee_filter_status'] ?? '',
        ];
        $employeeRecordsQuery = clone $employeeQuery;
        if ($employeeFilters['search'] !== '') {
            $search = '%'.$employeeFilters['search'].'%';
            $employeeRecordsQuery->where(function ($query) use ($search) {
                $query->where('full_name', 'like', $search)
                    ->orWhere('employee_number', 'like', $search)
                    ->orWhere('fingerprint_id', 'like', $search);
            });
        }
        $employeeRecordsQuery
            ->when($employeeFilters['outlet_id'] !== '', fn ($query) => $query->where('outlet_id', $employeeFilters['outlet_id']))
            ->when($employeeFilters['division_id'] !== '', fn ($query) => $query->where('division_id', $employeeFilters['division_id']))
            ->when($employeeFilters['position'] !== '', fn ($query) => $query->where('position', $employeeFilters['position']))
            ->when($employeeFilters['status'] !== '', fn ($query) => $query->where('employment_status', $employeeFilters['status']));
        $employeeRecords = $module === 'employees'
            ? (clone $employeeRecordsQuery)->with(['outlet', 'division', 'user'])->orderBy('full_name')->get()
            : collect();
        $employeeCount = $module === 'employees' ? (clone $employeeRecordsQuery)->count() : 0;
        $employeeTotalCount = $module === 'employees' ? (clone $employeeQuery)->count() : 0;
        $employeePositions = $module === 'employees'
            ? (clone $employeeQuery)->whereNotNull('position')->where('position', '!=', '')
                ->distinct()->orderBy('position')->pluck('position')
                ->merge(Employee::POSITION_OPTIONS)->unique()->values()
            : collect();
        $schedulePeople = $module === 'spv-schedule'
            ? User::whereIn('role', [User::ROLE_SUPERVISOR, User::ROLE_MANAGER])
                ->orderBy('name')->get()
            : collect();
        $scheduleOutlets = $module === 'spv-schedule'
            ? Outlet::query()->orderBy('name')->get(['id', 'name', 'code'])
            : collect();
        $scheduleUserOutletIds = $schedulePeople
            ->mapWithKeys(fn (User $person) => [$person->id => $this->scheduleOutletIds($person)])
            ->all();
        $scheduleRows = $module === 'spv-schedule'
            ? DB::table('spv_schedules')
                ->whereBetween('work_date', [$monthStartDate, $monthEndDate])
                ->when(
                    ($period['outlet_id'] ?? '') !== '',
                    fn ($query) => $query->whereExists(function ($query) use ($period) {
                        $query->selectRaw('1')
                            ->from('spv_schedule_shifts')
                            ->whereColumn('spv_schedule_shifts.schedule_id', 'spv_schedules.id')
                            ->where('spv_schedule_shifts.outlet_id', $period['outlet_id']);
                    }),
                )
                ->orderBy('work_date')->get()
            : collect();
        $scheduleShifts = $scheduleRows->isEmpty()
            ? collect()
            : DB::table('spv_schedule_shifts')
                ->join('outlets', 'outlets.id', '=', 'spv_schedule_shifts.outlet_id')
                ->whereIn('schedule_id', $scheduleRows->pluck('id'))
                ->when(
                    ($period['outlet_id'] ?? '') !== '',
                    fn ($query) => $query->where('spv_schedule_shifts.outlet_id', $period['outlet_id']),
                )
                ->orderBy('outlets.name')
                ->get([
                    'spv_schedule_shifts.schedule_id',
                    'spv_schedule_shifts.outlet_id',
                    'outlets.name as outlet_name',
                    'spv_schedule_shifts.start_time',
                    'spv_schedule_shifts.end_time',
                    'spv_schedule_shifts.is_off',
                ])
                ->groupBy('schedule_id');
        $scheduleRows->each(function ($schedule) use ($scheduleShifts) {
            $schedule->shifts = $scheduleShifts->get($schedule->id, collect());
        });
        $staffShiftOutlets = $module === 'staff-shifts'
            ? Outlet::query()->orderBy('name')->get(['id', 'name'])
            : collect();
        $staffShiftSummary = $module === 'staff-shifts'
            ? DB::table('outlets')
                ->leftJoin('employees', function ($join) {
                    $join->on('employees.outlet_id', '=', 'outlets.id')
                        ->where('employees.employment_status', '!=', Employee::STATUS_RESIGNED);
                })
                ->leftJoin('staff_schedules', function ($join) use ($monthStartDate, $monthEndDate) {
                    $join->on('staff_schedules.employee_id', '=', 'employees.id')
                        ->whereBetween('staff_schedules.work_date', [$monthStartDate, $monthEndDate])
                        ->where('staff_schedules.approval_status', 'approved');
                })
                ->when(isset($period['outlet_id']) && $period['outlet_id'] !== '', fn ($query) => $query->where('outlets.id', $period['outlet_id']))
                ->groupBy('outlets.id', 'outlets.name')
                ->orderBy('outlets.name')
                ->get([
                    'outlets.id',
                    'outlets.name',
                    DB::raw('COUNT(staff_schedules.id) as scheduled_shifts'),
                    DB::raw('COUNT(DISTINCT staff_schedules.employee_id) as scheduled_employees'),
                ])
            : collect();
        $staffShiftRows = $module === 'staff-shifts'
            ? DB::table('staff_schedules')
                ->join('employees', 'employees.id', '=', 'staff_schedules.employee_id')
                ->join('outlets', 'outlets.id', '=', 'employees.outlet_id')
                ->leftJoin('divisions', 'divisions.id', '=', 'employees.division_id')
                ->select(
                    'staff_schedules.work_date',
                    'staff_schedules.shift_code',
                    'staff_schedules.cashier_count',
                    'staff_schedules.warehouse_duty',
                    'staff_schedules.notes',
                    'employees.full_name',
                    'outlets.name as outlet_name',
                    'divisions.name as division_name',
                )
                ->whereBetween('staff_schedules.work_date', [$monthStartDate, $monthEndDate])
                ->where('staff_schedules.approval_status', 'approved')
                ->where('employees.employment_status', '!=', Employee::STATUS_RESIGNED)
                ->when(isset($period['outlet_id']) && $period['outlet_id'] !== '', fn ($query) => $query->where('outlets.id', $period['outlet_id']))
                ->orderBy('outlets.name')
                ->orderBy('staff_schedules.work_date')
                ->orderBy('employees.full_name')
                ->paginate(100)
                ->withQueryString()
            : collect();
        $payrollQuery = $module === 'payroll'
            ? DB::table('payrolls')
                ->join('employees', 'payrolls.employee_id', '=', 'employees.id')
                ->join('outlets', 'employees.outlet_id', '=', 'outlets.id')
                ->leftJoin('divisions', 'employees.division_id', '=', 'divisions.id')
                ->select(
                    'payrolls.*',
                    'employees.full_name',
                    'employees.position',
                    'employees.employment_status',
                    'employees.employee_number',
                    'employees.fingerprint_id',
                    'employees.bank_account_number',
                    'employees.hired_at',
                    'employees.training_ends_at',
                    'employees.contract_starts_at',
                    'employees.contract_ends_at',
                    'employees.outlet_id',
                    'outlets.name as outlet_name',
                    'outlets.code as outlet_code',
                    'divisions.name as division_name',
                    'divisions.code as division_code',
                )
                ->addSelect([
                    'active_warning_level' => DB::table('warning_letters')
                        ->selectRaw('MAX(warning_letters.level)')
                        ->whereColumn('warning_letters.employee_id', 'payrolls.employee_id')
                        ->where('warning_letters.status', 'issued')
                        ->whereDate('warning_letters.issued_at', '<=', Carbon::create($year, $month, 25)->toDateString())
                        ->whereDate('warning_letters.expires_at', '>=', Carbon::create($year, $month, 1)->toDateString()),
                    'bonus_held' => DB::table('warning_letters')
                        ->selectRaw('1')
                        ->whereColumn('warning_letters.employee_id', 'payrolls.employee_id')
                        ->whereDate('warning_letters.issued_at', '<=', Carbon::create($year, $month, 25)->toDateString())
                        ->whereDate('warning_letters.expires_at', '>=', Carbon::create($year, $month, 1)->toDateString())
                        ->where('warning_letters.status', 'issued')
                        ->limit(1),
                ])
                ->when($payrollOutletIds !== null, fn ($query) => $query->whereIn('employees.outlet_id', $payrollOutletIds))
                ->when(isset($period['outlet_id']), fn ($query) => $query->where('employees.outlet_id', $period['outlet_id']))
                ->when(($period['staff_filter'] ?? null) === 'contract', fn ($query) => $query->where('employees.employment_status', Employee::STATUS_CONTRACT))
                ->when(isset($period['employment_status']) && $period['employment_status'] !== 'all', fn ($query) => $query->where('employees.employment_status', $period['employment_status']))
                ->when(isset($period['payroll_status']) && $period['payroll_status'] !== 'all', function ($query) use ($period) {
                    if ($period['payroll_status'] === 'unpaid') {
                        return $query->where('payrolls.status', '!=', 'paid');
                    }

                    return $query->where('payrolls.status', $period['payroll_status']);
                })
                ->when(($period['payroll_search'] ?? '') !== '', function ($query) use ($period) {
                    $search = '%'.$period['payroll_search'].'%';

                    return $query->where(function ($query) use ($search) {
                        $query->where('employees.full_name', 'like', $search)
                            ->orWhere('employees.employee_number', 'like', $search)
                            ->orWhere('employees.fingerprint_id', 'like', $search);
                    });
                })
                ->where('period_month', $month)
                ->where('period_year', $year)
            : collect();
        $payrollRecords = $module === 'payroll'
            ? (clone $payrollQuery)->orderBy('outlet_name')->orderBy('full_name')->get()
            : collect();
        if ($module === 'payroll' && $payrollRecords->isNotEmpty()) {
            $periodStart = Carbon::create($year, $month, 1)->toDateString();
            $periodEnd = Carbon::create($year, $month, 25)->toDateString();
            $attendanceEnd = Carbon::parse($periodEnd)->greaterThan(today())
                ? today()->toDateString()
                : $periodEnd;
            $calendarEnd = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
            $employeeIds = $payrollRecords->pluck('employee_id');
            $schedulesByEmployee = DB::table('staff_schedules')
                ->whereIn('employee_id', $employeeIds)
                ->whereBetween('work_date', [$periodStart, $calendarEnd])
                ->where('approval_status', 'approved')
                ->get()
                ->groupBy('employee_id');
            $attendanceByEmployee = DB::table('attendance_logs')
                ->whereIn('employee_id', $employeeIds)
                ->whereBetween('work_date', [$periodStart, $attendanceEnd])
                ->get()
                ->groupBy('employee_id');
            $leaveRequestsByEmployee = DB::table('leave_requests')
                ->whereIn('employee_id', $employeeIds)
                ->whereIn('status', ['pending', 'approved'])
                ->get()
                ->groupBy('employee_id');
            $trainingDaysByEmployee = DB::table('attendance_logs')
                ->join('employees', 'employees.id', '=', 'attendance_logs.employee_id')
                ->whereIn(
                    'attendance_logs.employee_id',
                    $payrollRecords->where('employment_status', Employee::STATUS_TRAINING)->pluck('employee_id'),
                )
                ->whereNotNull('employees.hired_at')
                ->whereColumn('attendance_logs.work_date', '>=', 'employees.hired_at')
                ->where('attendance_logs.work_date', '<=', $attendanceEnd)
                ->whereIn('attendance_logs.absence_status', ['present', 'forgot_finger'])
                ->groupBy('attendance_logs.employee_id')
                ->select('attendance_logs.employee_id')
                ->selectRaw('COUNT(*) as training_days')
                ->pluck('training_days', 'employee_id');

            foreach ($payrollRecords as $payroll) {
                $schedules = $schedulesByEmployee->get($payroll->employee_id, collect());
                $attendanceLogs = $attendanceByEmployee->get($payroll->employee_id, collect());
                $leaveRequests = $leaveRequestsByEmployee->get($payroll->employee_id, collect());
                $workingSchedules = $schedules->whereNotIn('shift_code', ['OFF', 'IZIN', 'CUTI']);
                $scheduledWorkdayCount = $workingSchedules->count();
                $scheduledDatesToCutoff = $workingSchedules
                    ->where('work_date', '<=', $attendanceEnd)
                    ->pluck('work_date');
                $loggedDates = $attendanceLogs->pluck('work_date');
                $missingAttendanceDays = $scheduledDatesToCutoff->diff($loggedDates)->count();
                $shiftMismatchDays = $attendanceLogs->filter(function ($log) use ($payroll, $schedules) {
                    $schedule = $schedules->firstWhere('work_date', $log->work_date);
                    $scheduledStart = $this->shiftStart($schedule?->shift_code, $payroll->outlet_id);
                    if (! $scheduledStart || in_array($schedule?->shift_code, ['OFF', 'IZIN', 'CUTI'], true)) {
                        return false;
                    }

                    $times = collect(json_decode($log->punches, true, flags: JSON_THROW_ON_ERROR))
                        ->map(fn ($time) => substr((string) $time, 0, 8))
                        ->filter()
                        ->sort()
                        ->values();

                    return $times->count() >= 2
                        && abs($this->timeInMinutes($scheduledStart) - $this->timeInMinutes($times->first())) > 60;
                })->count();
                $fingerViolations = $attendanceLogs->where('absence_status', 'forgot_finger')->count();
                $lateMinutes = $attendanceLogs->where('exception_confirmed', false)
                    ->pluck('late_minutes')->map(fn ($minutes) => (int) $minutes)->all();
                $attendancePolicy = $policy->evaluateMonth(
                    $lateMinutes,
                    $fingerViolations,
                    $missingAttendanceDays > 0,
                );
                $monthlyOffRequests = $leaveRequests->filter(fn ($leave) => $leave->request_type === 'off'
                    && $leave->requested_date >= $periodStart
                    && $leave->requested_date <= $calendarEnd)->count();
                $offDays = $schedules->where('shift_code', 'OFF')->count() + $monthlyOffRequests;
                $contractLeaveStart = Carbon::parse($payroll->contract_starts_at ?? $payroll->hired_at ?? $periodStart);
                $contractLeaveEnd = Carbon::parse($payroll->contract_ends_at ?? $contractLeaveStart->copy()->addMonths(6));
                $contractLeaveDays = $leaveRequests->filter(fn ($leave) => $leave->request_type === 'contract_leave'
                    && $leave->requested_date >= $contractLeaveStart->toDateString()
                    && $leave->requested_date <= $contractLeaveEnd->toDateString())->count();
                $activeWarningLevel = (int) ($payroll->active_warning_level ?? 0);
                $expectedWarningLevel = (int) ($attendancePolicy['warning'] ?? 0);
                $expectedWarningDeduction = $activeWarningLevel >= 2 ? 200_000 : 0;
                $sopChecks = [
                    [
                        'label' => 'Hari kerja payroll vs jadwal',
                        'value' => "{$payroll->work_days} hari payroll · {$scheduledWorkdayCount} jadwal kerja",
                        'status' => $scheduledWorkdayCount === 0
                            ? 'review'
                            : ((int) $payroll->work_days === $scheduledWorkdayCount ? 'ok' : 'review'),
                    ],
                    [
                        'label' => 'OFF terjadwal/pengajuan tambahan',
                        'value' => "{$offDays}/4 hari pada jadwal bulan ini",
                        'status' => $offDays > 4 ? 'alert' : ($offDays < 4 ? 'review' : 'ok'),
                    ],
                    [
                        'label' => 'Cuti kontrak',
                        'value' => "{$contractLeaveDays}/6 hari pada periode kontrak",
                        'status' => $contractLeaveDays > 6 ? 'alert' : 'ok',
                    ],
                    [
                        'label' => 'Jadwal kerja tanpa presensi',
                        'value' => "{$missingAttendanceDays} hari sampai {$attendanceEnd}",
                        'status' => $missingAttendanceDays > 0 ? 'alert' : 'ok',
                    ],
                    [
                        'label' => 'Punch masuk tidak cocok dengan shift',
                        'value' => "{$shiftMismatchDays} hari; lembur dihitung dari shift yang cocok dengan fingerprint",
                        'status' => $shiftMismatchDays > 0 ? 'review' : 'ok',
                    ],
                    [
                        'label' => 'Finger tidak lengkap',
                        'value' => "{$fingerViolations} kali; tiap kejadian dihitung 4 jam kerja",
                        'status' => $fingerViolations > 3 ? 'alert' : 'ok',
                    ],
                    [
                        'label' => 'Telat kurang dari 10 menit',
                        'value' => "{$attendancePolicy['under_ten_count']} kali; potongan Rp ".number_format(max(0, $attendancePolicy['under_ten_count'] - 3) * 10_000, 0, ',', '.').'; SP1 jika lebih dari 10 kali',
                        'status' => $attendancePolicy['under_ten_count'] > 10 ? 'alert' : 'ok',
                    ],
                    [
                        'label' => 'Telat 10–30 menit',
                        'value' => "{$attendancePolicy['ten_to_thirty_count']} kali; potongan Rp ".number_format($attendancePolicy['ten_to_thirty_count'] * 20_000, 0, ',', '.').'; SP1 jika lebih dari 3 kali',
                        'status' => $attendancePolicy['ten_to_thirty_count'] > 3 ? 'alert' : 'ok',
                    ],
                    [
                        'label' => 'Telat lebih dari 30 menit',
                        'value' => "{$attendancePolicy['over_thirty_count']} kali; SP1 pada kejadian pertama, SP2 mulai kejadian kedua",
                        'status' => $attendancePolicy['over_thirty_count'] >= 2 ? 'alert' : ($attendancePolicy['over_thirty_count'] === 1 ? 'review' : 'ok'),
                    ],
                    [
                        'label' => 'Potongan telat di payroll',
                        'value' => 'Rp '.number_format((int) $payroll->late_deduction).' · seharusnya Rp '.number_format($attendancePolicy['penalty'], 0, ',', '.'),
                        'status' => (int) $payroll->late_deduction === $attendancePolicy['penalty'] ? 'ok' : 'alert',
                    ],
                    [
                        'label' => 'Potongan SP2 di payroll',
                        'value' => 'Rp '.number_format((int) $payroll->warning_deduction).' · seharusnya Rp '.number_format($expectedWarningDeduction, 0, ',', '.'),
                        'status' => (int) $payroll->warning_deduction === $expectedWarningDeduction ? 'ok' : 'alert',
                    ],
                    [
                        'label' => 'Potongan finger otomatis',
                        'value' => 'Rp '.number_format((int) $payroll->finger_deduction).' · SOP menghitung 4 jam kerja, bukan potongan otomatis setengah gaji',
                        'status' => (int) $payroll->finger_deduction === 0 ? 'ok' : 'review',
                    ],
                    [
                        'label' => 'SP aktif',
                        'value' => $expectedWarningLevel > $activeWarningLevel
                            ? "SP{$expectedWarningLevel} perlu diterbitkan menurut presensi"
                            : ($activeWarningLevel > 0 ? "SP{$activeWarningLevel}; bonus ditahan" : 'Tidak ada'),
                        'status' => $expectedWarningLevel > $activeWarningLevel ? 'alert' : 'ok',
                    ],
                ];
                if ($payroll->employment_status === Employee::STATUS_TRAINING) {
                    $trainingDays = $payroll->hired_at
                        ? (int) ($trainingDaysByEmployee[$payroll->employee_id] ?? 0)
                        : null;
                    $sopChecks[] = [
                        'label' => 'Masa training 90 hari kerja',
                        'value' => $trainingDays === null ? 'Tanggal mulai kerja belum diisi' : "{$trainingDays}/90 jadwal kerja",
                        'status' => $trainingDays === null ? 'review' : ($trainingDays >= 90 ? 'alert' : 'ok'),
                    ];
                }
                if ($payroll->employment_status === Employee::STATUS_CONTRACT) {
                    $contractDatesComplete = $payroll->contract_starts_at && $payroll->contract_ends_at;
                    $contractDurationMatches = false;
                    if ($contractDatesComplete) {
                        $expectedContractEnd = Carbon::parse($payroll->contract_starts_at)->addMonthsNoOverflow(6);
                        $contractEnd = Carbon::parse($payroll->contract_ends_at);
                        $contractDurationMatches = $contractEnd->isSameDay($expectedContractEnd)
                            || $contractEnd->isSameDay($expectedContractEnd->copy()->subDay());
                    }
                    $contractExpired = $payroll->contract_ends_at
                        && Carbon::parse($payroll->contract_ends_at)->lt(Carbon::parse($periodEnd))
                        ? 'Kontrak lewat tanggal akhir; perlu review status'
                        : 'Tanggal kontrak tercatat';
                    $eligibleForThr = $payroll->hired_at
                        && Carbon::parse($payroll->hired_at)->addYearNoOverflow()->lte(Carbon::parse($periodEnd));
                    $sopChecks[] = [
                        'label' => 'Masa kontrak 6 bulan',
                        'value' => ! $contractDatesComplete
                            ? 'Tanggal mulai/akhir kontrak belum lengkap'
                            : ($contractDurationMatches ? $contractExpired : 'Durasi tanggal kontrak bukan 6 bulan'),
                        'status' => ! $contractDatesComplete
                            || ! $contractDurationMatches
                            || str_starts_with($contractExpired, 'Kontrak lewat')
                            ? 'review'
                            : 'ok',
                    ];
                    $sopChecks[] = [
                        'label' => 'Kelayakan THR',
                        'value' => ! $payroll->hired_at
                            ? 'Tanggal mulai kerja belum diisi'
                            : ($eligibleForThr ? 'Masa kerja 1 tahun tercapai; verifikasi pembayaran THR' : 'Belum memenuhi 1 tahun berdasarkan tanggal mulai'),
                        'status' => ! $payroll->hired_at || $eligibleForThr ? 'review' : 'ok',
                    ];
                }
                $payroll->sop_checks = $sopChecks;
            }
        }
        $payrollOutlets = $module === 'payroll'
            ? Outlet::query()->when($payrollOutletIds !== null, fn ($query) => $query->whereIn('id', $payrollOutletIds))->orderBy('name')->get()
            : collect();
        $kpiImports = $module === 'payroll'
            ? DB::table('kpi_imports')
                ->join('outlets', 'outlets.id', '=', 'kpi_imports.outlet_id')
                ->join('users', 'users.id', '=', 'kpi_imports.uploaded_by')
                ->when($payrollOutletIds !== null, fn ($query) => $query->whereIn('kpi_imports.outlet_id', $payrollOutletIds))
                ->orderByDesc('kpi_imports.updated_at')
                ->get([
                    'kpi_imports.*',
                    'outlets.name as outlet_name',
                    'users.name as uploader_name',
                ])
            : collect();
        $attendanceOutletIds = match (true) {
            $module !== 'attendance' => null,
            $request->user()->role === User::ROLE_LEADER => [$this->leaderProfile($request->user())->outlet_id],
            $request->user()->role === User::ROLE_SUPERVISOR => $this->scheduleOutletIds($request->user()),
            default => null,
        };
        $attendanceEmployeeIds = $module === 'attendance'
            && in_array($request->user()->role, [User::ROLE_LEADER, User::ROLE_SUPERVISOR], true)
            ? $employees->pluck('id')->all()
            : null;
        $attendanceFilters = [
            'date_from' => $period['date_from'] ?? '',
            'date_to' => $period['date_to'] ?? '',
            'status' => $period['attendance_status'] ?? '',
            'search' => trim($period['attendance_search'] ?? ''),
            'outlet_id' => $period['attendance_outlet_id'] ?? '',
        ];
        $attendanceOutlets = $module === 'attendance'
            ? Outlet::query()
                ->whereIn('id', $attendanceOutletIds ?? $this->scheduleOutletIds($request->user()))
                ->orderBy('name')->get()
            : collect();
        $attendanceSummary = ['total' => 0, 'employees' => 0, 'late' => 0, 'incomplete' => 0];
        if ($module === 'attendance') {
            $attendanceSummaryQuery = DB::table('attendance_logs')
                ->join('employees', 'attendance_logs.employee_id', '=', 'employees.id')
                ->when($attendanceOutletIds !== null, fn ($query) => $query->whereIn('employees.outlet_id', $attendanceOutletIds))
                ->when($attendanceEmployeeIds !== null, fn ($query) => $query->whereIn('employees.id', $attendanceEmployeeIds))
                ->whereBetween('attendance_logs.work_date', [$monthStartDate, $monthEndDate])
                ->when($attendanceFilters['date_from'] !== '', fn ($query) => $query->where('attendance_logs.work_date', '>=', $attendanceFilters['date_from']))
                ->when($attendanceFilters['date_to'] !== '', fn ($query) => $query->where('attendance_logs.work_date', '<=', $attendanceFilters['date_to']))
                ->when($attendanceFilters['outlet_id'] !== '', fn ($query) => $query->where('employees.outlet_id', $attendanceFilters['outlet_id']))
                ->when(
                    $attendanceFilters['status'] === 'late',
                    fn ($query) => $query->where('attendance_logs.late_minutes', '>', 0),
                )
                ->when(
                    $attendanceFilters['status'] !== '' && $attendanceFilters['status'] !== 'late',
                    fn ($query) => $query->where('attendance_logs.absence_status', $attendanceFilters['status']),
                )
                ->when($attendanceFilters['search'] !== '', function ($query) use ($attendanceFilters) {
                    $search = '%'.$attendanceFilters['search'].'%';

                    $query->where(function ($query) use ($search) {
                        $query->where('employees.full_name', 'like', $search)
                            ->orWhere('employees.employee_number', 'like', $search)
                            ->orWhere('employees.fingerprint_id', 'like', $search);
                    });
                });
            $attendanceSummary = (array) (clone $attendanceSummaryQuery)
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('COUNT(DISTINCT employees.id) as employees')
                ->selectRaw('SUM(CASE WHEN attendance_logs.late_minutes > 0 THEN 1 ELSE 0 END) as late')
                ->selectRaw("SUM(CASE WHEN attendance_logs.absence_status = 'forgot_finger' THEN 1 ELSE 0 END) as incomplete")
                ->first();
            $attendanceSummary = array_map(
                fn ($value) => (int) ($value ?? 0),
                $attendanceSummary,
            );
        }
        $employeeOutletIds = $employees->pluck('outlet_id')->filter()->unique()->values();
        $importOutletCandidates = [
            $period['import_outlet_id'] ?? null,
            $period['outlet_id'] ?? null,
            $employeeFilters['outlet_id'] ?: null,
            $employeeOutletIds->count() === 1 ? $employeeOutletIds->first() : null,
            $latestAttendanceImport?->outlet_id,
            $attendanceOutlets->count() === 1 ? $attendanceOutlets->first()->id : null,
        ];
        $defaultImportOutletId = collect($importOutletCandidates)
            ->first(fn ($outletId) => $outletId && $attendanceOutlets->contains('id', $outletId));
        $attendanceExportOutletId = $attendanceFilters['outlet_id']
            ?: ($period['import_outlet_id'] ?? $defaultImportOutletId);
        $payrollSummary = [
            'base_salary' => $payrollRecords->sum(fn ($payroll) => (int) $payroll->work_days * (int) $payroll->daily_salary),
            'overtime' => $payrollRecords->sum(fn ($payroll) => $this->payrollOvertimePay($payroll, (int) $payroll->daily_salary)),
            'bonus' => $payrollRecords->sum(fn ($payroll) => $payroll->bonus_held ? 0 : (int) $payroll->bonus),
            'gross' => $payrollRecords->sum('gross_total'),
            'finger_deduction' => $payrollRecords->sum('finger_deduction'),
            'late_deduction' => $payrollRecords->sum('late_deduction'),
            'material_deduction' => $payrollRecords->sum('material_deduction'),
            'warning_deduction' => $payrollRecords->sum('warning_deduction'),
            'cash_advance' => $payrollRecords->sum('cash_advance'),
            'deductions' => $payrollRecords->sum('deduction_total'),
            'net' => $payrollRecords->sum('net_total'),
        ];
        $bonusEmployees = $module === 'payroll-bonuses'
            ? $this->employeesFor($request->user())
                ->with(['outlet', 'division'])
                ->whereIn('employment_status', [Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT])
                ->when(
                    ($period['outlet_id'] ?? '') !== '',
                    fn ($query) => $query->where('outlet_id', $period['outlet_id']),
                )
                ->orderBy('full_name')->get()
            : collect();
        $bonusOverrides = $module === 'payroll-bonuses'
            ? DB::table('employee_bonus_periods')
                ->where('period_month', $month)
                ->where('period_year', $year)
                ->whereIn('employee_id', $bonusEmployees->pluck('id'))
                ->get()->keyBy('employee_id')
            : collect();
        $approvalFilters = [
            'date_from' => $period['approval_date_from'] ?? '',
            'date_to' => $period['approval_date_to'] ?? '',
            'outlet_id' => $period['approval_outlet_id'] ?? '',
            'division_id' => $period['approval_division_id'] ?? '',
            'status' => $period['approval_status'] ?? 'all',
            'search' => trim($period['approval_search'] ?? ''),
        ];
        $approvalOutletIds = $request->user()->role === User::ROLE_SUPERVISOR
            ? $this->scheduleOutletIds($request->user())
            : null;
        $approvalOutlets = Outlet::query()
            ->when($approvalOutletIds !== null, fn ($query) => $query->whereIn('id', $approvalOutletIds))
            ->orderBy('name')
            ->get();
        $approvalDivisions = Division::orderBy('name')->get();
        $maintenanceApprovals = $module === 'approvals'
            ? DB::table('maintenance_forms')
                ->join('outlets', 'outlets.id', '=', 'maintenance_forms.outlet_id')
                ->join('divisions', 'divisions.id', '=', 'maintenance_forms.division_id')
                ->leftJoin('users as submitters', 'submitters.id', '=', 'maintenance_forms.created_by')
                ->leftJoin('employees as submitter_profiles', 'submitter_profiles.user_id', '=', 'submitters.id')
                ->select(
                    'maintenance_forms.*',
                    'outlets.name as outlet_name',
                    'divisions.name as division_name',
                    DB::raw('COALESCE(submitter_profiles.full_name, submitters.name) as submitter_name'),
                )
                ->when($approvalOutletIds !== null, fn ($query) => $query->whereIn('maintenance_forms.outlet_id', $approvalOutletIds))
                ->when($approvalFilters['outlet_id'] !== '', fn ($query) => $query->where('maintenance_forms.outlet_id', $approvalFilters['outlet_id']))
                ->when($approvalFilters['division_id'] !== '', fn ($query) => $query->where('maintenance_forms.division_id', $approvalFilters['division_id']))
                ->when($approvalFilters['date_from'] !== '', fn ($query) => $query->whereDate('maintenance_forms.reported_at', '>=', $approvalFilters['date_from']))
                ->when($approvalFilters['date_to'] !== '', fn ($query) => $query->whereDate('maintenance_forms.reported_at', '<=', $approvalFilters['date_to']))
                ->when($approvalFilters['status'] !== 'all', fn ($query) => $query->where('maintenance_forms.approval_status', $approvalFilters['status']))
                ->when($approvalFilters['search'] !== '', function ($query) use ($approvalFilters) {
                    $search = '%'.$approvalFilters['search'].'%';

                    $query->where(function ($query) use ($search) {
                        $query->where('submitter_profiles.full_name', 'like', $search)
                            ->orWhere('submitters.name', 'like', $search)
                            ->orWhere('maintenance_forms.item_name', 'like', $search)
                            ->orWhere('maintenance_forms.details', 'like', $search)
                            ->orWhere('outlets.name', 'like', $search)
                            ->orWhere('divisions.name', 'like', $search);
                    });
                })
                ->orderByDesc('maintenance_forms.reported_at')
                ->paginate(25, ['*'], 'maintenance_page')
                ->withQueryString()
            : collect();
        $approvalBriefings = $module === 'approvals'
            ? DB::table('briefing_points')
                ->join('outlets', 'outlets.id', '=', 'briefing_points.outlet_id')
                ->join('divisions', 'divisions.id', '=', 'briefing_points.division_id')
                ->leftJoin('users as submitters', 'submitters.id', '=', 'briefing_points.created_by')
                ->leftJoin('employees as submitter_profiles', 'submitter_profiles.user_id', '=', 'submitters.id')
                ->select(
                    'briefing_points.*',
                    'outlets.name as outlet_name',
                    'divisions.name as division_name',
                    DB::raw('COALESCE(submitter_profiles.full_name, submitters.name) as submitter_name'),
                )
                ->when($approvalOutletIds !== null, fn ($query) => $query->whereIn('briefing_points.outlet_id', $approvalOutletIds))
                ->when($approvalFilters['outlet_id'] !== '', fn ($query) => $query->where('briefing_points.outlet_id', $approvalFilters['outlet_id']))
                ->when($approvalFilters['division_id'] !== '', fn ($query) => $query->where('briefing_points.division_id', $approvalFilters['division_id']))
                ->when($approvalFilters['date_from'] !== '', fn ($query) => $query->whereDate('briefing_points.period_date', '>=', $approvalFilters['date_from']))
                ->when($approvalFilters['date_to'] !== '', fn ($query) => $query->whereDate('briefing_points.period_date', '<=', $approvalFilters['date_to']))
                ->when($approvalFilters['status'] !== 'all', fn ($query) => $query->where('briefing_points.approval_status', $approvalFilters['status']))
                ->when($approvalFilters['search'] !== '', function ($query) use ($approvalFilters) {
                    $search = '%'.$approvalFilters['search'].'%';

                    $query->where(function ($query) use ($search) {
                        $query->where('submitter_profiles.full_name', 'like', $search)
                            ->orWhere('submitters.name', 'like', $search)
                            ->orWhere('briefing_points.point_brief', 'like', $search)
                            ->orWhere('briefing_points.notes', 'like', $search)
                            ->orWhere('outlets.name', 'like', $search)
                            ->orWhere('divisions.name', 'like', $search);
                    });
                })
                ->orderByDesc('briefing_points.period_date')
                ->paginate(25, ['*'], 'briefing_page')
                ->withQueryString()
            : collect();
        $leaveApprovals = $module === 'approvals'
            ? DB::table('leave_requests')
                ->join('employees', 'employees.id', '=', 'leave_requests.employee_id')
                ->join('outlets', 'outlets.id', '=', 'employees.outlet_id')
                ->leftJoin('divisions', 'divisions.id', '=', 'employees.division_id')
                ->leftJoin('employees as replacements', 'replacements.id', '=', 'leave_requests.replacement_employee_id')
                ->select(
                    'leave_requests.*',
                    'employees.full_name',
                    'employees.outlet_id',
                    'employees.division_id',
                    'outlets.name as outlet_name',
                    'divisions.name as division_name',
                    'replacements.full_name as replacement_name',
                )
                ->when($approvalOutletIds !== null, fn ($query) => $query->whereIn('employees.outlet_id', $approvalOutletIds))
                ->when($approvalFilters['outlet_id'] !== '', fn ($query) => $query->where('employees.outlet_id', $approvalFilters['outlet_id']))
                ->when($approvalFilters['division_id'] !== '', fn ($query) => $query->where('employees.division_id', $approvalFilters['division_id']))
                ->when($approvalFilters['date_from'] !== '', fn ($query) => $query->whereDate('leave_requests.requested_date', '>=', $approvalFilters['date_from']))
                ->when($approvalFilters['date_to'] !== '', fn ($query) => $query->whereDate('leave_requests.requested_date', '<=', $approvalFilters['date_to']))
                ->when($approvalFilters['status'] !== 'all', fn ($query) => $query->where('leave_requests.status', $approvalFilters['status']))
                ->when($approvalFilters['search'] !== '', function ($query) use ($approvalFilters) {
                    $search = '%'.$approvalFilters['search'].'%';

                    $query->where(function ($query) use ($search) {
                        $query->where('employees.full_name', 'like', $search)
                            ->orWhere('leave_requests.reason', 'like', $search)
                            ->orWhere('outlets.name', 'like', $search)
                            ->orWhere('divisions.name', 'like', $search);
                    });
                })
                ->orderByDesc('leave_requests.requested_date')
                ->paginate(25, ['*'], 'leave_page')
                ->withQueryString()
            : collect();
        $exceptionApprovals = $module === 'approvals'
            ? DB::table('attendance_exceptions')
                ->join('employees', 'employees.id', '=', 'attendance_exceptions.employee_id')
                ->join('outlets', 'outlets.id', '=', 'employees.outlet_id')
                ->leftJoin('divisions', 'divisions.id', '=', 'employees.division_id')
                ->select(
                    'attendance_exceptions.*',
                    'employees.full_name',
                    'employees.outlet_id',
                    'employees.division_id',
                    'outlets.name as outlet_name',
                    'divisions.name as division_name',
                )
                ->when($approvalOutletIds !== null, fn ($query) => $query->whereIn('employees.outlet_id', $approvalOutletIds))
                ->when($approvalFilters['outlet_id'] !== '', fn ($query) => $query->where('employees.outlet_id', $approvalFilters['outlet_id']))
                ->when($approvalFilters['division_id'] !== '', fn ($query) => $query->where('employees.division_id', $approvalFilters['division_id']))
                ->when($approvalFilters['date_from'] !== '', fn ($query) => $query->whereDate('attendance_exceptions.work_date', '>=', $approvalFilters['date_from']))
                ->when($approvalFilters['date_to'] !== '', fn ($query) => $query->whereDate('attendance_exceptions.work_date', '<=', $approvalFilters['date_to']))
                ->when($approvalFilters['status'] !== 'all', fn ($query) => $query->where('attendance_exceptions.status', $approvalFilters['status']))
                ->when($approvalFilters['search'] !== '', function ($query) use ($approvalFilters) {
                    $search = '%'.$approvalFilters['search'].'%';

                    $query->where(function ($query) use ($search) {
                        $query->where('employees.full_name', 'like', $search)
                            ->orWhere('attendance_exceptions.reason', 'like', $search)
                            ->orWhere('attendance_exceptions.exception_type', 'like', $search)
                            ->orWhere('outlets.name', 'like', $search)
                            ->orWhere('divisions.name', 'like', $search);
                    });
                })
                ->orderByDesc('attendance_exceptions.work_date')
                ->paginate(25, ['*'], 'exception_page')
                ->withQueryString()
            : collect();
        $scheduleSubmissions = $module === 'approvals'
            ? DB::table('staff_schedule_submissions')
                ->join('outlets', 'outlets.id', '=', 'staff_schedule_submissions.outlet_id')
                ->join('divisions', 'divisions.id', '=', 'staff_schedule_submissions.division_id')
                ->join('users as submitters', 'submitters.id', '=', 'staff_schedule_submissions.submitted_by')
                ->leftJoin('employees as submitter_profiles', 'submitter_profiles.user_id', '=', 'submitters.id')
                ->select(
                    'staff_schedule_submissions.*',
                    'outlets.name as outlet_name',
                    'divisions.name as division_name',
                    DB::raw('COALESCE(submitter_profiles.full_name, submitters.name) as submitter_name'),
                )
                ->selectSub(
                    DB::table('staff_schedule_submission_items')
                        ->selectRaw('COUNT(*)')
                        ->whereColumn('staff_schedule_submission_items.submission_id', 'staff_schedule_submissions.id'),
                    'schedule_count',
                )
                ->when($approvalOutletIds !== null, fn ($query) => $query->whereIn('staff_schedule_submissions.outlet_id', $approvalOutletIds))
                ->when($approvalFilters['outlet_id'] !== '', fn ($query) => $query->where('staff_schedule_submissions.outlet_id', $approvalFilters['outlet_id']))
                ->when($approvalFilters['division_id'] !== '', fn ($query) => $query->where('staff_schedule_submissions.division_id', $approvalFilters['division_id']))
                ->when($approvalFilters['status'] !== 'all', fn ($query) => $query->where('staff_schedule_submissions.status', $approvalFilters['status']))
                ->when($approvalFilters['date_from'] !== '', fn ($query) => $query->whereDate('staff_schedule_submissions.period_end', '>=', $approvalFilters['date_from']))
                ->when($approvalFilters['date_to'] !== '', fn ($query) => $query->whereDate('staff_schedule_submissions.period_start', '<=', $approvalFilters['date_to']))
                ->when($approvalFilters['search'] !== '', function ($query) use ($approvalFilters) {
                    $search = '%'.$approvalFilters['search'].'%';
                    $query->where(function ($query) use ($search) {
                        $query->where('submitter_profiles.full_name', 'like', $search)
                            ->orWhere('submitters.name', 'like', $search)
                            ->orWhere('outlets.name', 'like', $search)
                            ->orWhere('divisions.name', 'like', $search);
                    });
                })
                ->orderByDesc('staff_schedule_submissions.period_start')
                ->orderByDesc('staff_schedule_submissions.created_at')
                ->paginate(25, ['*'], 'schedule_submission_page')
                ->withQueryString()
            : collect();
        $scheduleSubmissionRows = $module === 'approvals'
            ? DB::table('staff_schedule_submission_items')
                ->join('employees', 'employees.id', '=', 'staff_schedule_submission_items.employee_id')
                ->whereIn('staff_schedule_submission_items.submission_id', $scheduleSubmissions->getCollection()->pluck('id'))
                ->orderBy('staff_schedule_submission_items.work_date')
                ->orderBy('employees.full_name')
                ->get([
                    'staff_schedule_submission_items.*',
                    'employees.full_name',
                ])
                ->groupBy('submission_id')
            : collect();
        $warningFilters = [
            'search' => trim($period['warning_search'] ?? ''),
            'level' => $period['warning_level'] ?? 'all',
            'status' => $period['warning_status'] ?? 'all',
            'date_from' => $period['warning_date_from'] ?? '',
            'date_to' => $period['warning_date_to'] ?? '',
        ];
        $warningRecords = collect();
        if ($module === 'warnings') {
            $warningRecords = DB::table('warning_letters')
                ->join('employees', 'warning_letters.employee_id', '=', 'employees.id')
                ->leftJoin('outlets', 'outlets.id', '=', 'employees.outlet_id')
                ->leftJoin('divisions', 'divisions.id', '=', 'employees.division_id')
                ->leftJoin('users as issuers', 'issuers.id', '=', 'warning_letters.issued_by')
                ->select(
                    'warning_letters.*',
                    'employees.full_name',
                    'employees.employee_number',
                    'employees.outlet_id',
                    'employees.division_id',
                    'outlets.name as outlet_name',
                    'divisions.name as division_name',
                    'issuers.name as issuer_name',
                )
                ->addSelect([
                    'pending_change_request_id' => DB::table('warning_letter_change_requests')
                        ->select('id')
                        ->whereColumn('warning_letter_id', 'warning_letters.id')
                        ->where('status', 'pending')
                        ->limit(1),
                ])
                ->when(
                    $request->user()->role === User::ROLE_SUPERVISOR,
                    fn ($query) => $query->whereIn('employees.outlet_id', $this->scheduleOutletIds($request->user())),
                )
                ->when($warningFilters['search'] !== '', function ($query) use ($warningFilters) {
                    $search = '%'.$warningFilters['search'].'%';

                    $query->where(fn ($query) => $query
                        ->where('employees.full_name', 'like', $search)
                        ->orWhere('employees.employee_number', 'like', $search)
                        ->orWhere('warning_letters.reason', 'like', $search));
                })
                ->when($warningFilters['level'] !== 'all', fn ($query) => $query->where('warning_letters.level', (int) $warningFilters['level']))
                ->when($warningFilters['date_from'] !== '', fn ($query) => $query->whereDate('warning_letters.issued_at', '>=', $warningFilters['date_from']))
                ->when($warningFilters['date_to'] !== '', fn ($query) => $query->whereDate('warning_letters.issued_at', '<=', $warningFilters['date_to']))
                ->when($warningFilters['status'] === 'pending', fn ($query) => $query->where('warning_letters.status', 'pending'))
                ->when($warningFilters['status'] === 'rejected', fn ($query) => $query->where('warning_letters.status', 'rejected'))
                ->when($warningFilters['status'] === 'revoked', fn ($query) => $query->where('warning_letters.status', 'revoked'))
                ->when($warningFilters['status'] === 'active', fn ($query) => $query
                    ->where('warning_letters.status', 'issued')
                    ->where(fn ($query) => $query->where('warning_letters.level', 3)
                        ->orWhereDate('warning_letters.expires_at', '>=', today()->toDateString())))
                ->when($warningFilters['status'] === 'expired', fn ($query) => $query
                    ->where('warning_letters.status', 'issued')
                    ->where('warning_letters.level', '<', 3)
                    ->whereDate('warning_letters.expires_at', '<', today()->toDateString()))
                ->orderByDesc('warning_letters.issued_at')
                ->paginate(25, ['*'], 'warning_page')
                ->withQueryString();
        }
        $data = match ($module) {
            'employees' => [
                'employees' => $employeeRecords,
                'employeeFilters' => $employeeFilters,
                'employeeCount' => $employeeCount,
                'employeeTotalCount' => $employeeTotalCount,
                'employeePositions' => $employeePositions,
                'leaderProfile' => $request->user()->role === User::ROLE_LEADER
                    ? $this->leaderProfile($request->user())->loadMissing(['outlet', 'division'])
                    : null,
                'outlets' => $request->user()->isAdmin()
                    ? Outlet::orderBy('name')->get()
                    : Outlet::whereIn('id', $request->user()->role === User::ROLE_LEADER
                        ? array_filter([$this->leaderProfile($request->user())->outlet_id])
                        : $this->scheduleOutletIds($request->user()))->orderBy('name')->get(),
                'divisions' => Division::where('is_active', true)
                    ->when(
                        $request->user()->role === User::ROLE_LEADER,
                        fn ($query) => $query->whereKey($this->leaderProfile($request->user())->division_id),
                    )
                    ->orderBy('name')->get(),
                'available_users' => $request->user()->isAdmin()
                    ? User::where('role', User::ROLE_USER)->whereDoesntHave('employee')->orderBy('name')->get()
                    : collect(),
            ],
            'schedules' => [
                'employees' => $employees,
                'schedules' => DB::table('staff_schedules')
                    ->leftJoin('employees as overtime_replacement_employees', 'overtime_replacement_employees.id', '=', 'staff_schedules.overtime_replacement_employee_id')
                    ->leftJoin('staff_schedule_submissions', 'staff_schedule_submissions.id', '=', 'staff_schedules.submission_id')
                    ->whereIn('staff_schedules.employee_id', $employees->pluck('id'))
                    ->whereBetween('staff_schedules.work_date', [$monthStartDate, $monthEndDate])
                    ->orderBy('staff_schedules.work_date')
                    ->get([
                        'staff_schedules.*',
                        'overtime_replacement_employees.full_name as overtime_replacement_name',
                        'staff_schedule_submissions.decision_note as submission_decision_note',
                    ]),
                'week' => $scheduleWeek,
                'weekCount' => $scheduleWeekCount,
            ],
            'staff-shifts' => [
                'staffShiftOutlets' => $staffShiftOutlets,
                'staffShiftSummary' => $staffShiftSummary,
                'staffShiftRows' => $staffShiftRows,
            ],
            'leave' => [
                'employees' => $employees,
                'replacementEmployees' => $employees
                    ->reject(fn (Employee $employee) => $employee->employment_status === Employee::STATUS_RESIGNED)
                    ->values(),
                'attendanceExceptionEmployees' => $employees
                    ->whereIn('employment_status', [Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT])
                    ->values(),
                'requests' => DB::table('leave_requests')
                    ->when($request->user()->role === User::ROLE_USER, fn ($query) => $query->where('employee_id', $request->user()->employee?->id ?? ''))
                    ->when($request->user()->role === User::ROLE_LEADER, fn ($query) => $query->whereIn('employee_id', $employees->pluck('id')))
                    ->whereBetween('requested_date', [$monthStartDate, $monthEndDate])
                    ->orderByDesc('requested_date')->get(),
                'exception_requests' => DB::table('attendance_exceptions')
                    ->join('employees', 'employees.id', '=', 'attendance_exceptions.employee_id')
                    ->when($request->user()->role === User::ROLE_USER, fn ($query) => $query->where('employee_id', $request->user()->employee?->id ?? ''))
                    ->when($request->user()->role === User::ROLE_LEADER, fn ($query) => $query->whereIn('employee_id', $employees->pluck('id')))
                    ->whereBetween('work_date', [$monthStartDate, $monthEndDate])
                    ->orderByDesc('work_date')
                    ->select('attendance_exceptions.*', 'employees.full_name')
                    ->get(),
            ],
            'maintenance' => [
                'forms' => DB::table('maintenance_forms')
                    ->when($request->user()->role === User::ROLE_LEADER, function ($query) use ($request) {
                        $profile = $this->leaderProfile($request->user());

                        return $query->where('outlet_id', $profile->outlet_id)->where('division_id', $profile->division_id);
                    })
                    ->whereBetween('reported_at', [$monthStartDate, $monthEndDate])->orderByDesc('reported_at')->get(),
                'outlets' => Outlet::orderBy('name')->get(),
                'divisions' => Division::where('is_active', true)->orderBy('name')->get(),
            ],
            'briefings' => [
                'briefings' => $briefings = DB::table('briefing_points')
                    ->when($request->user()->role === User::ROLE_LEADER, function ($query) use ($request) {
                        $profile = $this->leaderProfile($request->user());

                        return $query->where('outlet_id', $profile->outlet_id)->where('division_id', $profile->division_id);
                    })
                    ->whereBetween('period_date', [$monthStartDate, $monthEndDate])->orderByDesc('period_date')->get(),
                'briefingItems' => DB::table('briefing_checklist_items')
                    ->whereIn('briefing_id', $briefings->pluck('id'))
                    ->orderBy('sort_order')
                    ->get()
                    ->groupBy('briefing_id'),
                'outlets' => Outlet::orderBy('name')->get(),
                'divisions' => Division::where('is_active', true)->orderBy('name')->get(),
            ],
            'spv-schedule' => [
                'people' => $schedulePeople,
                'scheduleUserOutletIds' => $scheduleUserOutletIds,
                'schedules' => $scheduleRows,
                'scheduleOutlets' => $scheduleOutlets,
            ],
            'spv-assignments' => [
                'supervisors' => User::where('role', User::ROLE_SUPERVISOR)->orderBy('name')->get(),
                'outlets' => Outlet::orderBy('name')->get(),
                'assignments' => DB::table('spv_outlet_assignments')->get()
                    ->groupBy('user_id')->map(fn ($rows) => $rows->pluck('outlet_id')->all()),
            ],
            'attendance' => [
                'defaultImportOutletId' => $defaultImportOutletId,
                'showAufaAttendanceNotice' => $this->isAufaAccount($request->user()),
                'keyholderToleranceRules' => DB::table('attendance_keyholder_tolerances')
                    ->join('outlets', 'outlets.id', '=', 'attendance_keyholder_tolerances.outlet_id')
                    ->whereIn('attendance_keyholder_tolerances.outlet_id', $attendanceOutletIds ?? $this->scheduleOutletIds($request->user()))
                    ->whereBetween('attendance_keyholder_tolerances.work_date', [
                        Carbon::create($year, $month, 1)->subMonth()->day(26)->toDateString(),
                        Carbon::create($year, $month, 25)->toDateString(),
                    ])
                    ->orderBy('attendance_keyholder_tolerances.work_date')
                    ->get([
                        'attendance_keyholder_tolerances.*',
                        'outlets.name as outlet_name',
                    ]),
                'imports' => DB::table('attendance_imports')
                    ->leftJoin('outlets', 'outlets.id', '=', 'attendance_imports.outlet_id')
                    ->when(
                        $request->user()->role === User::ROLE_SUPERVISOR,
                        fn ($query) => $query->where('attendance_imports.uploaded_by', $request->user()->id),
                    )
                    ->when(
                        $attendanceOutletIds !== null,
                        fn ($query) => $query->whereIn('attendance_imports.outlet_id', $attendanceOutletIds),
                    )
                    ->orderByDesc('attendance_imports.created_at')
                    ->limit(30)
                    ->get(['attendance_imports.*', 'outlets.name as outlet_name']),
                'logs' => tap(
                    DB::table('attendance_logs')
                        ->join('employees', 'attendance_logs.employee_id', '=', 'employees.id')
                        ->leftJoin('outlets', 'outlets.id', '=', 'employees.outlet_id')
                        ->leftJoin('staff_schedules', function ($join) {
                            $join->on('staff_schedules.employee_id', '=', 'attendance_logs.employee_id')
                                    ->on('staff_schedules.work_date', '=', 'attendance_logs.work_date')
                                    ->where('staff_schedules.approval_status', 'approved');
                        })
                        ->leftJoin('attendance_keyholder_tolerances', function ($join) {
                            $join->on('attendance_keyholder_tolerances.outlet_id', '=', 'employees.outlet_id')
                                ->on('attendance_keyholder_tolerances.work_date', '=', 'attendance_logs.work_date');
                        })
                        ->leftJoin('employees as replaced_employees', 'replaced_employees.id', '=', 'staff_schedules.overtime_replacement_employee_id')
                        ->select(
                            'attendance_logs.*',
                            'employees.full_name',
                            'employees.fingerprint_id',
                            'outlets.name as outlet_name',
                            'attendance_keyholder_tolerances.manual_punch_time as keyholder_manual_punch_time',
                            'staff_schedules.shift_code as scheduled_shift_code',
                            'staff_schedules.overtime_shift_code',
                            'staff_schedules.overtime_replacement_employee_id',
                            'replaced_employees.full_name as overtime_replacement_name',
                        )
                        ->when($attendanceOutletIds !== null, fn ($query) => $query->whereIn('employees.outlet_id', $attendanceOutletIds))
                        ->when($attendanceEmployeeIds !== null, fn ($query) => $query->whereIn('employees.id', $attendanceEmployeeIds))
                        ->whereBetween('attendance_logs.work_date', [$monthStartDate, $monthEndDate])
                        ->when(isset($period['attendance_outlet_id']) && $period['attendance_outlet_id'] !== '', fn ($query) => $query->where('employees.outlet_id', $period['attendance_outlet_id']))
                        ->when(isset($period['date_from']), fn ($query) => $query->where('attendance_logs.work_date', '>=', $period['date_from']))
                        ->when(isset($period['date_to']), fn ($query) => $query->where('attendance_logs.work_date', '<=', $period['date_to']))
                        ->when(
                            ($period['attendance_status'] ?? '') === 'late',
                            fn ($query) => $query->where('attendance_logs.late_minutes', '>', 0),
                        )
                        ->when(
                            isset($period['attendance_status']) && $period['attendance_status'] !== 'late',
                            fn ($query) => $query->where('attendance_logs.absence_status', $period['attendance_status']),
                        )
                        ->when(($period['attendance_search'] ?? '') !== '', function ($query) use ($period) {
                            $search = '%'.$period['attendance_search'].'%';

                            $query->where(function ($query) use ($search) {
                                $query->where('employees.full_name', 'like', $search)
                                    ->orWhere('employees.employee_number', 'like', $search)
                                    ->orWhere('employees.fingerprint_id', 'like', $search);
                            });
                        })
                        ->orderByDesc('attendance_logs.work_date')
                        ->orderBy('employees.full_name')
                        ->paginate(50)
                        ->withQueryString(),
                    function ($logs) use ($employees) {
                        $employeesById = $employees->keyBy('id');
                        $logs->getCollection()->each(function ($log) use ($employeesById) {
                            $employee = $employeesById->get($log->employee_id);
                            $times = collect(json_decode($log->punches, true) ?: [])
                                ->map(fn ($time) => substr((string) $time, 0, 8))
                                ->filter()
                                ->sort()
                                ->values();
                            $expectedShiftCode = $log->overtime_shift_code ?: $log->scheduled_shift_code;
                            $workedShiftCode = $employee && $times->count() >= 2
                                ? $this->resolveWorkedShiftCode(
                                    $expectedShiftCode,
                                    $log->verified_shift_code,
                                    $times,
                                    $employee,
                                )
                                : null;
                            $log->expected_shift_code = $expectedShiftCode;
                            $log->is_overtime_replacement = (bool) (
                                $log->overtime_shift_code
                                && $log->overtime_replacement_employee_id
                            );
                            $log->worked_shift_code = $workedShiftCode;
                            $log->shift_mismatch = (bool) (
                                $workedShiftCode
                                && $expectedShiftCode
                                && (string) $workedShiftCode !== (string) $expectedShiftCode
                            );
                            $log->shift_review_required = $times->count() >= 2 && $workedShiftCode === null;
                        });
                    },
                ),
                'employees' => $employees,
                'attendanceOutlets' => $attendanceOutlets,
                'attendanceFilters' => $attendanceFilters,
                'attendanceExportOutletId' => $attendanceExportOutletId,
                'attendanceSummary' => $attendanceSummary,
            ],
            'approvals' => [
                'maintenance' => $maintenanceApprovals,
                'briefings' => $approvalBriefings,
                'briefingItems' => DB::table('briefing_checklist_items')
                    ->whereIn('briefing_id', $approvalBriefings->getCollection()->pluck('id'))
                    ->orderBy('sort_order')
                    ->get()
                    ->groupBy('briefing_id'),
                'leave_requests' => $leaveApprovals,
                'exception_requests' => $exceptionApprovals,
                'scheduleSubmissions' => $scheduleSubmissions,
                'scheduleSubmissionRows' => $scheduleSubmissionRows,
                'approvalFilters' => $approvalFilters,
                'approvalOutlets' => $approvalOutlets,
                'approvalDivisions' => $approvalDivisions,
            ],
            'warnings' => [
                'warnings' => $warningRecords,
                'warningFilters' => $warningFilters,
                'warningChangeRequests' => DB::table('warning_letter_change_requests')
                    ->join('warning_letters', 'warning_letters.id', '=', 'warning_letter_change_requests.warning_letter_id')
                    ->join('employees', 'employees.id', '=', 'warning_letter_change_requests.employee_id')
                    ->leftJoin('users as requesters', 'requesters.id', '=', 'warning_letter_change_requests.requested_by')
                    ->select(
                        'warning_letter_change_requests.*',
                        'warning_letters.level',
                        'warning_letters.reason as current_reason',
                        'warning_letters.reason_type as current_reason_type',
                        'warning_letters.issued_at as current_issued_at',
                        'employees.full_name',
                        'employees.outlet_id',
                        'requesters.name as requester_name',
                    )
                    ->when(
                        $request->user()->role === User::ROLE_SUPERVISOR,
                        fn ($query) => $query->whereIn('employees.outlet_id', $this->scheduleOutletIds($request->user())),
                    )
                    ->where('warning_letter_change_requests.status', 'pending')
                    ->orderBy('warning_letter_change_requests.created_at')->get(),
                'employees' => $this->employeesFor($request->user())
                    ->whereIn('employment_status', [Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT])
                    ->with(['outlet', 'division'])->orderBy('full_name')->get(),
            ],
            'payroll' => [
                'payrolls' => $payrollRecords,
                'payrollSummary' => $payrollSummary,
                'kpiImports' => $kpiImports,
                'employees' => Employee::with(['outlet', 'division'])
                    ->when($payrollOutletIds !== null, fn ($query) => $query->whereIn('outlet_id', $payrollOutletIds))
                    ->orderBy('full_name')->get(),
                'outlets' => $payrollOutlets,
                'payrollCount' => $payrollRecords->count(),
                'pendingAttendanceEmployees' => DB::table('attendance_logs')
                    ->join('employees', 'employees.id', '=', 'attendance_logs.employee_id')
                    ->where('employees.employment_status', Employee::STATUS_PENDING_ASSIGNMENT)
                    ->when($payrollOutletIds !== null, fn ($query) => $query->whereIn('employees.outlet_id', $payrollOutletIds))
                    ->whereBetween('attendance_logs.work_date', [
                        Carbon::create($year, $month, 1)->toDateString(),
                        Carbon::create($year, $month, 25)->toDateString(),
                    ])
                    ->distinct()
                    ->count('employees.id'),
            ],
            'payroll-bonuses' => [
                'bonusEmployees' => $bonusEmployees,
                'bonusOverrides' => $bonusOverrides,
                'outlets' => Outlet::query()->orderBy('name')->get(),
            ],
            default => abort(404),
        };

        return view('operations.module', [
            'module' => $module,
            'title' => $this->moduleTitle($module),
            'month' => $month,
            'year' => $year,
            'months' => $this->monthNames(),
            'navigation' => config('operations.navigation.'.($request->user()->role), []),
            ...$data,
        ]);
    }

    public function exportSchedules(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeModule($request, 'schedules');
        $period = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2100',
        ]);
        $employees = $this->employeesFor($request->user())
            ->where('employment_status', '!=', Employee::STATUS_RESIGNED)
            ->with(['division', 'outlet'])
            ->get()
            ->sortBy(fn (Employee $employee) => ($employee->division?->name ?? 'Divisi belum ditentukan').'|'.$employee->full_name)
            ->values();
        $schedules = DB::table('staff_schedules')
            ->leftJoin('employees as replacement_employees', 'replacement_employees.id', '=', 'staff_schedules.overtime_replacement_employee_id')
            ->whereIn('staff_schedules.employee_id', $employees->pluck('id'))
            ->where('staff_schedules.approval_status', 'approved')
            ->whereBetween('staff_schedules.work_date', [
                Carbon::create($period['year'], $period['month'], 1)->toDateString(),
                Carbon::create($period['year'], $period['month'], 1)->endOfMonth()->toDateString(),
            ])
            ->orderBy('staff_schedules.employee_id')
            ->orderBy('staff_schedules.work_date')
            ->get([
                'staff_schedules.employee_id',
                'staff_schedules.work_date',
                'staff_schedules.shift_code',
                'staff_schedules.cashier_count',
                'staff_schedules.warehouse_duty',
                'staff_schedules.overtime_shift_code',
                'replacement_employees.full_name as overtime_replacement_name',
            ]);

        $spreadsheet = new Spreadsheet;
        $monthName = $this->monthNames()[(int) $period['month']];
        $this->addMonthlyScheduleMatrix(
            $spreadsheet,
            $employees,
            $schedules,
            (int) $period['year'],
            (int) $period['month'],
            $monthName,
        );
        $filename = sprintf('jadwal-shift-%04d-%02d.xlsx', $period['year'], $period['month']);

        return response()->streamDownload(
            static function () use ($spreadsheet): void {
                (new Xlsx($spreadsheet))->save('php://output');
                $spreadsheet->disconnectWorksheets();
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private function addMonthlyScheduleMatrix(
        Spreadsheet $spreadsheet,
        Collection $employees,
        Collection $schedules,
        int $year,
        int $month,
        string $monthName,
    ): void {
        $monthStart = Carbon::create($year, $month, 1)->startOfDay();
        $daysInMonth = $monthStart->daysInMonth;
        $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($daysInMonth + 1);
        $schedulesByEmployee = $schedules
            ->groupBy('employee_id')
            ->map(fn (Collection $employeeSchedules) => $employeeSchedules->keyBy(
                fn ($schedule) => substr((string) $schedule->work_date, 0, 10),
            ));
        $outletNames = $employees->pluck('outlet.name')->filter()->unique()->values();
        $multipleOutlets = $outletNames->count() > 1;
        $weekdayLabels = ['SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB', 'MIN'];
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jadwal Bulanan');
        $sheet->mergeCells('A1:'.$lastColumn.'1');
        $sheet->setCellValue('A1', 'JADWAL SHIFT KARYAWAN');
        $sheet->mergeCells('A2:'.$lastColumn.'2');
        $outletLabel = $multipleOutlets ? 'Semua outlet dalam cakupan akses' : ($outletNames->first() ?: 'Outlet belum ditentukan');
        $sheet->setCellValue('A2', $outletLabel.'  |  Periode '.$monthName.' '.$year);
        $sheet->mergeCells('A3:'.$lastColumn.'3');
        $sheet->setCellValue(
            'A3',
            'Diekspor '.now()->format('d/m/Y H:i').'  |  '.$daysInMonth.' hari dalam periode',
        );
        $sheet->mergeCells('A4:'.$lastColumn.'4');
        $sheet->setCellValue('A4', 'Warna: Shift 1 biru · Shift 2 kuning · Middle ungu · OFF merah · Izin/Cuti merah muda. 1K/2K = jumlah kasir. Piket dan shift pengganti tercantum di sel jadwal; geser ke kanan untuk melihat akhir bulan.');
        $sheet->setCellValue('A5', $multipleOutlets ? 'NAMA / DIVISI / OUTLET' : 'NAMA / DIVISI');

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = $monthStart->copy()->day($day);
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day + 1);
            $sheet->setCellValue($column.'5', $weekdayLabels[$date->dayOfWeekIso - 1]."\n".$date->format('d/m'));
        }

        $row = 6;
        foreach ($employees->groupBy(fn (Employee $employee) => $employee->division?->name ?? 'Divisi belum ditentukan') as $divisionName => $team) {
            $sheet->mergeCells('A'.$row.':'.$lastColumn.$row);
            $sheet->setCellValue('A'.$row, mb_strtoupper((string) $divisionName));
            $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E2E8F0']],
                'alignment' => ['vertical' => 'center'],
            ]);
            $sheet->getRowDimension($row)->setRowHeight(23);
            $row++;

            foreach ($team as $employee) {
                $employeeLabel = $employee->full_name;
                if ($multipleOutlets && $employee->outlet?->name) {
                    $employeeLabel .= "\n".$employee->outlet->name;
                }
                $sheet->setCellValueExplicit('A'.$row, $employeeLabel, DataType::TYPE_STRING);
                $sheet->getStyle('A'.$row)->getFont()->setBold(true);
                $records = $schedulesByEmployee->get($employee->id, collect());
                $maxLines = 1;

                for ($day = 1; $day <= $daysInMonth; $day++) {
                    $date = $monthStart->copy()->day($day);
                    $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day + 1);
                    $schedule = $records->get($date->toDateString());
                    $cellText = '—';
                    $fillColor = 'F8FAFC';
                    $fontColor = '64748B';

                    if ($schedule) {
                        $shiftCode = (string) $schedule->shift_code;
                        $cellText = match ($shiftCode) {
                            '1' => 'Shift 1',
                            '2' => 'Shift 2',
                            'MIDDLE' => 'Middle',
                            'OFF' => 'OFF',
                            'IZIN' => 'IZIN',
                            'CUTI' => 'CUTI',
                            default => $shiftCode,
                        };
                        if (in_array($shiftCode, ['1', '2'], true) && (int) $schedule->cashier_count > 0) {
                            $cellText .= "\n".$schedule->cashier_count.'K kasir';
                        }
                        $colorCode = $schedule->overtime_shift_code ?: $shiftCode;
                        [$fillColor, $fontColor] = match ($colorCode) {
                            '1' => ['DBEAFE', '1E3A8A'],
                            '2' => ['FEF3C7', '92400E'],
                            'MIDDLE' => ['EDE9FE', '5B21B6'],
                            'OFF' => ['FEE2E2', '991B1B'],
                            'IZIN', 'CUTI' => ['FFE4E6', '9F1239'],
                            default => ['E2E8F0', '334155'],
                        };
                        if ($schedule->overtime_shift_code) {
                            $cellText = ($shiftCode === 'OFF' ? 'Jadwal pribadi: OFF' : 'Jadwal pribadi: '.$cellText)
                                ."\nPengganti: Shift ".$schedule->overtime_shift_code;
                            if ($schedule->overtime_replacement_name) {
                                $cellText .= "\nMenggantikan: ".$schedule->overtime_replacement_name;
                            }
                        }
                        if ($schedule->warehouse_duty) {
                            $cellText .= "\nPiket";
                        }
                        $maxLines = max($maxLines, substr_count($cellText, "\n") + 1);
                    }

                    $sheet->setCellValueExplicit($column.$row, $cellText, DataType::TYPE_STRING);
                    $sheet->getStyle($column.$row)->applyFromArray([
                        'font' => ['bold' => (bool) $schedule, 'color' => ['rgb' => $fontColor]],
                        'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => $fillColor]],
                        'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
                        'borders' => [
                            'bottom' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'CBD5E1']],
                        ],
                    ]);
                }

                $sheet->getStyle('A'.$row)->getAlignment()->setVertical('center')->setWrapText(true);
                $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->getBorders()->getBottom()
                    ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
                    ->getColor()->setRGB('CBD5E1');
                $sheet->getRowDimension($row)->setRowHeight(max(30, $maxLines * 16));
                $row++;
            }
        }

        if ($employees->isEmpty()) {
            $sheet->mergeCells('A6:'.$lastColumn.'6');
            $sheet->setCellValue('A6', 'Belum ada staf aktif dalam cakupan jadwal ini.');
        }

        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => 'center'],
        ]);
        $sheet->getStyle('A2:'.$lastColumn.'2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '334155']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E2E8F0']],
            'alignment' => ['vertical' => 'center'],
        ]);
        $sheet->getStyle('A3:'.$lastColumn.'3')->applyFromArray([
            'font' => ['size' => 11, 'color' => ['rgb' => '475569']],
            'alignment' => ['vertical' => 'center'],
        ]);
        $sheet->getStyle('A4:'.$lastColumn.'4')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '334155']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F1F5F9']],
            'alignment' => ['vertical' => 'center', 'wrapText' => true],
        ]);
        $sheet->getStyle('A5:'.$lastColumn.'5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
        ]);
        $sheet->getStyle('A5')->getAlignment()->setHorizontal('left');
        $sheet->getColumnDimension('A')->setWidth(29);
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day + 1))->setWidth(14);
        }
        foreach ([1 => 32, 2 => 24, 3 => 22, 4 => 36, 5 => 34] as $headerRow => $height) {
            $sheet->getRowDimension($headerRow)->setRowHeight($height);
        }
        $sheet->getStyle('A1:'.$lastColumn.$row)->getFont()->setName('Aptos');
        $sheet->freezePane('B6');
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(0)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(false);
        $sheet->getPageMargins()->setTop(0.35)->setBottom(0.35)->setLeft(0.25)->setRight(0.25);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 5);
        $sheet->getPageSetup()->setColumnsToRepeatAtLeftByStartAndEnd('A', 'A');
        $sheet->getHeaderFooter()->setOddFooter('&LInternal · Jadwal Operasional&CHalaman &P dari &N&R'.$monthName.' '.$year);

        $spreadsheet->setActiveSheetIndex(0);
    }

    public function exportAttendance(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeModule($request, 'attendance');
        abort_unless(
            in_array($request->user()->role, [User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN], true),
            403,
        );

        $period = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2100',
            'outlet_id' => [
                'required',
                'string',
                'exists:outlets,id',
                Rule::in($this->scheduleOutletIds($request->user())),
            ],
            'date_from' => 'sometimes|nullable|date_format:Y-m-d',
            'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);
        $outlet = Outlet::query()->findOrFail($period['outlet_id']);
        $periodStart = Carbon::create($period['year'], $period['month'], 1)->toDateString();
        $periodEnd = Carbon::create($period['year'], $period['month'], 1)->endOfMonth()->toDateString();
        $logs = DB::table('attendance_logs')
            ->join('employees', 'employees.id', '=', 'attendance_logs.employee_id')
            ->where('employees.outlet_id', $outlet->id)
            ->whereBetween('attendance_logs.work_date', [$periodStart, $periodEnd])
            ->when(
                ($period['date_from'] ?? '') !== '',
                fn ($query) => $query->where('attendance_logs.work_date', '>=', $period['date_from']),
            )
            ->when(
                ($period['date_to'] ?? '') !== '',
                fn ($query) => $query->where('attendance_logs.work_date', '<=', $period['date_to']),
            )
            ->orderBy('attendance_logs.work_date')
            ->orderBy('employees.full_name')
            ->get([
                'attendance_logs.*',
                'employees.full_name',
                'employees.employee_number',
                'employees.fingerprint_id',
            ]);
        $offSchedules = DB::table('staff_schedules')
            ->join('employees', 'employees.id', '=', 'staff_schedules.employee_id')
            ->where('employees.outlet_id', $outlet->id)
            ->where('staff_schedules.approval_status', 'approved')
            ->where('staff_schedules.shift_code', 'OFF')
            ->whereBetween('staff_schedules.work_date', [$periodStart, $periodEnd])
            ->when(
                ($period['date_from'] ?? '') !== '',
                fn ($query) => $query->where('staff_schedules.work_date', '>=', $period['date_from']),
            )
            ->when(
                ($period['date_to'] ?? '') !== '',
                fn ($query) => $query->where('staff_schedules.work_date', '<=', $period['date_to']),
            )
            ->get([
                'staff_schedules.employee_id',
                'staff_schedules.work_date',
                'employees.full_name',
                'employees.employee_number',
                'employees.fingerprint_id',
            ]);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Presensi Bulanan');
        $monthName = $this->monthNames()[(int) $period['month']];
        $monthStart = Carbon::create($period['year'], $period['month'], 1)->startOfDay();
        $daysInMonth = $monthStart->daysInMonth;
        $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($daysInMonth + 2);
        $logsByEmployee = $logs->groupBy('employee_id');
        $offSchedulesByEmployee = $offSchedules->groupBy('employee_id');
        $employeeIds = $logsByEmployee->keys()
            ->merge($offSchedulesByEmployee->keys())
            ->unique()
            ->sortBy(fn ($employeeId) => mb_strtolower(
                $logsByEmployee->get($employeeId)?->first()->full_name
                    ?? $offSchedulesByEmployee->get($employeeId)?->first()->full_name
                    ?? '',
            ));

        $sheet->mergeCells('A1:'.$lastColumn.'1');
        $sheet->setCellValue('A1', 'REKAP PRESENSI KARYAWAN');
        $sheet->mergeCells('A2:B2');
        $sheet->setCellValue('A2', 'OUTLET: '.$outlet->name);
        $sheet->mergeCells('C2:'.$lastColumn.'2');
        $sheet->setCellValue('C2', mb_strtoupper($monthName.' '.$period['year']));
        $sheet->setCellValue('A3', 'ID / FP');
        $sheet->setCellValue('B3', 'NAMA STAF');

        $weekdayLabels = ['SEN', 'SEL', 'RAB', 'KAM', 'JUM', 'SAB', 'MIN'];
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = $monthStart->copy()->day($day);
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day + 2);
            $sheet->setCellValue($column.'3', $weekdayLabels[$date->dayOfWeekIso - 1]."\n".$date->format('d/m'));
        }

        $dateRangeStart = max($periodStart, $period['date_from'] ?? $periodStart);
        $dateRangeEnd = min($periodEnd, $period['date_to'] ?? $periodEnd);
        $sheet->mergeCells('A4:'.$lastColumn.'4');
        $sheet->setCellValue(
            'A4',
            'Diekspor '.now()->format('d/m/Y H:i').' · '.$logs->count().' catatan presensi · '.$offSchedules->count().' jadwal OFF · Hijau: hadir · Kuning: terlambat · Merah: OFF / fingerprint tidak lengkap · '
                .Carbon::parse($dateRangeStart)->format('d/m').'–'.Carbon::parse($dateRangeEnd)->format('d/m'),
        );

        $row = 5;
        foreach ($employeeIds as $employeeId) {
            $staffLogs = $logsByEmployee->get($employeeId, collect());
            $staffOffSchedules = $offSchedulesByEmployee->get($employeeId, collect());
            $staffRecord = $staffLogs->first() ?? $staffOffSchedules->first();
            $employeeIdentifiers = collect([$staffRecord->employee_number, $staffRecord->fingerprint_id])
                ->filter()
                ->unique()
                ->values();
            $sheet->setCellValueExplicit('A'.$row, $employeeIdentifiers->isNotEmpty() ? $employeeIdentifiers->implode("\n") : '—', DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B'.$row, $staffRecord->full_name, DataType::TYPE_STRING);
            $logsByDate = $staffLogs->keyBy(fn ($log) => substr((string) $log->work_date, 0, 10));
            $offSchedulesByDate = $staffOffSchedules->keyBy(fn ($schedule) => substr((string) $schedule->work_date, 0, 10));
            $maxPunchCount = 1;

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date = $monthStart->copy()->day($day)->toDateString();
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day + 2);
                $log = $logsByDate->get($date);
                $offSchedule = $offSchedulesByDate->get($date);
                $cellText = '';
                $fillColor = ($row % 2 === 0) ? 'F8FAFC' : 'FFFFFF';
                $fontColor = '0F172A';

                if ($log) {
                    $times = collect(json_decode((string) $log->punches, true) ?: [])
                        ->map(fn ($time) => substr((string) $time, 0, 8))
                        ->filter()
                        ->sort()
                        ->values();
                    $cellText = $times->implode("\n");
                    if ($cellText === '') {
                        $cellText = $log->absence_status === 'forgot_finger' ? 'Finger tidak lengkap' : '—';
                    }
                    $maxPunchCount = max($maxPunchCount, $times->count());
                    [$fillColor, $fontColor] = match (true) {
                        $log->absence_status === 'forgot_finger' => ['FEE2E2', '991B1B'],
                        (int) $log->late_minutes > 0 => ['FEF3C7', '92400E'],
                        default => ['DCFCE7', '166534'],
                    };
                } elseif ($offSchedule) {
                    $cellText = 'OFF';
                    [$fillColor, $fontColor] = ['FEE2E2', '991B1B'];
                }

                $sheet->setCellValueExplicit($column.$row, $cellText, DataType::TYPE_STRING);
                $sheet->getStyle($column.$row)->applyFromArray([
                    'font' => ['bold' => (bool) ($log || $offSchedule), 'color' => ['rgb' => $fontColor]],
                    'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => $fillColor]],
                    'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
                    'borders' => [
                        'allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'CBD5E1']],
                    ],
                ]);
            }

            $sheet->getStyle('A'.$row.':B'.$row)->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => '0F172A']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => ($row % 2 === 0) ? 'F8FAFC' : 'FFFFFF']],
                'alignment' => ['vertical' => 'center', 'wrapText' => true],
                'borders' => [
                    'allBorders' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'CBD5E1']],
                ],
            ]);
            $sheet->getStyle('A'.$row)->getAlignment()->setHorizontal('center');
            $sheet->getRowDimension($row)->setRowHeight(max(32, $maxPunchCount * 18));
            $row++;
        }

        if ($employeeIds->isEmpty()) {
            $sheet->mergeCells('A5:'.$lastColumn.'5');
            $sheet->setCellValue('A5', 'Belum ada catatan presensi untuk outlet dan periode ini.');
        }

        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => 'center'],
        ]);
        $sheet->getStyle('A2:B2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '334155']],
            'alignment' => ['vertical' => 'center', 'wrapText' => true],
        ]);
        $sheet->getStyle('C2:'.$lastColumn.'2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'C2410C']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center'],
        ]);
        $sheet->getStyle('A3:'.$lastColumn.'3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '1E293B']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
        ]);
        $sheet->getStyle('A4:'.$lastColumn.'4')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => '334155']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'F1F5F9']],
            'alignment' => ['vertical' => 'center', 'wrapText' => true],
        ]);
        $sheet->getColumnDimension('A')->setWidth(17);
        $sheet->getColumnDimension('B')->setWidth(25);
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $sheet->getColumnDimension(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($day + 2))->setWidth(13);
        }
        $sheet->getRowDimension(1)->setRowHeight(32);
        $sheet->getRowDimension(2)->setRowHeight(26);
        $sheet->getRowDimension(3)->setRowHeight(34);
        $sheet->getRowDimension(4)->setRowHeight(28);
        $sheet->getStyle('A1:'.$lastColumn.max(5, $row - 1))->getFont()->setName('Aptos');
        $sheet->freezePane('C4');
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(0)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(false);
        $sheet->getPageMargins()->setTop(0.35)->setBottom(0.35)->setLeft(0.25)->setRight(0.25);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 4);
        $sheet->getPageSetup()->setColumnsToRepeatAtLeftByStartAndEnd('A', 'B');
        $sheet->getHeaderFooter()->setOddHeader('&CZocco Coffee Roastery');
        $sheet->getHeaderFooter()->setOddFooter('&LInternal · Rekap Presensi&CHalaman &P dari &N&R'.$monthName.' '.$period['year']);
        $filename = sprintf('rekap-presensi-%s-%04d-%02d.xlsx', Str::slug($outlet->name), $period['year'], $period['month']);

        return response()->streamDownload(
            static function () use ($spreadsheet): void {
                (new Xlsx($spreadsheet))->save('php://output');
                $spreadsheet->disconnectWorksheets();
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function exportSpvSchedules(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeModule($request, 'spv-schedule');
        $period = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2100',
            'outlet_id' => 'sometimes|nullable|string|exists:outlets,id',
        ]);
        $schedules = DB::table('spv_schedules')
            ->join('users', 'users.id', '=', 'spv_schedules.user_id')
            ->leftJoin('spv_schedule_shifts', 'spv_schedule_shifts.schedule_id', '=', 'spv_schedules.id')
            ->leftJoin('outlets', 'outlets.id', '=', 'spv_schedule_shifts.outlet_id')
            ->whereBetween('spv_schedules.work_date', [
                Carbon::create($period['year'], $period['month'], 1)->toDateString(),
                Carbon::create($period['year'], $period['month'], 1)->endOfMonth()->toDateString(),
            ])
            ->when(
                ($period['outlet_id'] ?? '') !== '',
                fn ($query) => $query->where('spv_schedule_shifts.outlet_id', $period['outlet_id']),
            )
            ->orderBy('spv_schedules.work_date')
            ->orderBy('users.name')
            ->orderBy('outlets.name')
            ->get([
                'spv_schedules.work_date',
                'spv_schedules.is_off as day_is_off',
                'spv_schedules.daily_activity',
                'spv_schedules.updated_at',
                'users.name as person_name',
                'spv_schedule_shifts.outlet_id as shift_outlet_id',
                'outlets.name as outlet_name',
                'spv_schedule_shifts.start_time',
                'spv_schedule_shifts.end_time',
                'spv_schedule_shifts.is_off as outlet_is_off',
            ]);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jadwal SPV');
        $monthName = $this->monthNames()[(int) $period['month']];
        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A1', 'JADWAL SHIFT SPV / MANAGER');
        $sheet->mergeCells('A2:J2');
        $sheet->setCellValue('A2', 'Zocco Coffee Roastery  |  Periode '.$monthName.' '.$period['year']);
        $sheet->mergeCells('A3:J3');
        $sheet->setCellValue('A3', 'Diekspor '.now()->format('d/m/Y H:i').'  |  Total jadwal outlet: '.$schedules->count());
        $sheet->fromArray([[
            'Tanggal',
            'Hari',
            'Nama SPV / Manager',
            'Outlet',
            'Jam mulai',
            'Jam selesai',
            'Status outlet',
            'Status hari',
            'Aktivitas harian',
            'Terakhir diperbarui',
        ]], null, 'A5');

        foreach ($schedules as $index => $schedule) {
            $date = Carbon::parse($schedule->work_date);
            $hasOutletShift = $schedule->shift_outlet_id !== null;
            $outletIsOff = $hasOutletShift && (bool) $schedule->outlet_is_off;
            $dayIsOff = (bool) $schedule->day_is_off;
            $sheet->fromArray([[
                $date->format('d/m/Y'),
                $date->locale('id')->isoFormat('dddd'),
                $schedule->person_name,
                $hasOutletShift ? ($schedule->outlet_name ?: '—') : '—',
                $hasOutletShift && ! $outletIsOff && $schedule->start_time ? substr($schedule->start_time, 0, 5) : '—',
                $hasOutletShift && ! $outletIsOff && $schedule->end_time ? substr($schedule->end_time, 0, 5) : '—',
                ! $hasOutletShift ? 'Belum diatur' : ($outletIsOff ? 'OFF' : 'Masuk'),
                $dayIsOff ? 'OFF' : 'Terjadwal',
                $schedule->daily_activity ?: '—',
                Carbon::parse($schedule->updated_at)->format('d/m/Y H:i'),
            ]], null, 'A'.($index + 6));
        }

        $lastRow = max(6, $schedules->count() + 5);
        if ($schedules->isEmpty()) {
            $sheet->mergeCells('A6:J6');
            $sheet->setCellValue('A6', 'Belum ada jadwal SPV/Manager untuk periode ini.');
        }
        $sheet->getStyle('A1:J1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0F172A']],
            'alignment' => ['vertical' => 'center'],
        ]);
        $sheet->getStyle('A2:J2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '334155']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'E2E8F0']],
        ]);
        $sheet->getStyle('A3:J3')->applyFromArray([
            'font' => ['size' => 10, 'italic' => true, 'color' => ['rgb' => '475569']],
        ]);
        $sheet->getStyle('A5:J5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '334155']],
            'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true],
        ]);
        if ($schedules->isNotEmpty()) {
            $sheet->getStyle('A6:J'.$lastRow)->applyFromArray([
                'borders' => [
                    'bottom' => ['borderStyle' => 'thin', 'color' => ['rgb' => 'CBD5E1']],
                ],
                'alignment' => ['vertical' => 'center', 'wrapText' => true],
            ]);
            for ($row = 6; $row <= $lastRow; $row++) {
                if ($row % 2 === 0) {
                    $sheet->getStyle('A'.$row.':J'.$row)->getFill()
                        ->setFillType('solid')->getStartColor()->setRGB('F8FAFC');
                }
            }
            $sheet->getStyle('A6:B'.$lastRow)->getAlignment()->setHorizontal('center');
            $sheet->getStyle('E6:H'.$lastRow)->getAlignment()->setHorizontal('center');
            $sheet->getStyle('J6:J'.$lastRow)->getAlignment()->setHorizontal('center');
        }
        foreach ([
            'A' => 14,
            'B' => 14,
            'C' => 26,
            'D' => 24,
            'E' => 12,
            'F' => 12,
            'G' => 15,
            'H' => 15,
            'I' => 42,
            'J' => 21,
        ] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $sheet->getRowDimension(1)->setRowHeight(32);
        $sheet->getRowDimension(2)->setRowHeight(23);
        $sheet->getRowDimension(3)->setRowHeight(20);
        $sheet->getRowDimension(5)->setRowHeight(30);
        $sheet->getStyle('A1:J'.$lastRow)->getFont()->setName('Aptos');
        $sheet->freezePane('A6');
        $sheet->setAutoFilter('A5:J'.$lastRow);
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setFitToPage(true);
        $sheet->getPageMargins()->setTop(0.35)->setBottom(0.35)->setLeft(0.25)->setRight(0.25);
        $sheet->getHeaderFooter()->setOddHeader('&CZocco Coffee Roastery');
        $sheet->getHeaderFooter()->setOddFooter('&LInternal · Jadwal SPV&CHalaman &P dari &N&R'.$monthName.' '.$period['year']);
        $filename = sprintf('jadwal-spv-manager-%04d-%02d.xlsx', $period['year'], $period['month']);

        return response()->streamDownload(
            static function () use ($spreadsheet): void {
                (new Xlsx($spreadsheet))->save('php://output');
                $spreadsheet->disconnectWorksheets();
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function exportPayroll(Request $request, string $id): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeModule($request, 'payroll');
        $payrollQuery = DB::table('payrolls')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->join('outlets', 'outlets.id', '=', 'employees.outlet_id')
            ->leftJoin('divisions', 'divisions.id', '=', 'employees.division_id')
            ->where('payrolls.id', $id);
        if ($request->user()->role === User::ROLE_SUPERVISOR) {
            $payrollQuery->whereIn('employees.outlet_id', $this->scheduleOutletIds($request->user()));
        }
        $payroll = $payrollQuery->first([
            'payrolls.*',
            'employees.full_name',
            'employees.employee_number',
            'employees.position',
            'employees.bank_name',
            'employees.bank_account_number',
            'employees.bank_account_holder',
            'outlets.name as outlet_name',
            'divisions.name as division_name',
        ]);
        abort_unless($payroll, 404);
        $shiftOvertimePay = (int) $payroll->overtime_shift_pay;
        if ($shiftOvertimePay === 0) {
            $shiftOvertimePay = (int) $payroll->overtime_shifts * (int) $payroll->overtime_shift_rate;
        }
        $hourlyOvertimePay = (int) $payroll->overtime_minutes > 0
            ? (int) round((int) $payroll->overtime_minutes * (int) $payroll->daily_salary / 480)
            : (int) round((float) $payroll->overtime_hours * floor((int) $payroll->daily_salary / 8));

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Slip Gaji');
        $sheet->fromArray([
            ['SLIP GAJI KARYAWAN'],
            ['Nama', $payroll->full_name],
            ['Nomor karyawan', $payroll->employee_number ?: '—'],
            ['Outlet', $payroll->outlet_name],
            ['Divisi / posisi', $payroll->division_name ?: $payroll->position ?: '—'],
            ['Nama bank', $payroll->bank_name ?: '—'],
            ['Nomor rekening', $payroll->bank_account_number ?: '—'],
            ['Nama pemilik rekening', $payroll->bank_account_holder ?: '—'],
            ['Periode', $this->monthNames()[(int) $payroll->period_month].' '.$payroll->period_year],
            ['Status', strtoupper($payroll->status)],
            ['Hari kerja', (int) $payroll->work_days],
            ['Gaji per hari', (int) $payroll->daily_salary],
            ['Lembur shift', $shiftOvertimePay],
            ['Lembur jam', $hourlyOvertimePay],
            ['Bonus', (int) $payroll->bonus],
            ['Total pendapatan', (int) $payroll->gross_total],
            ['Potongan fingerprint', (int) $payroll->finger_deduction],
            ['Potongan terlambat', (int) $payroll->late_deduction],
            ['Potongan bahan', (int) $payroll->material_deduction],
            ['Kasbon', (int) $payroll->cash_advance],
            ['Potongan peringatan', (int) $payroll->warning_deduction],
            ['Total potongan', (int) $payroll->deduction_total],
            ['Gaji diterima', (int) $payroll->net_total],
            ['Keterangan', $payroll->notes ?: '—'],
        ], null, 'A1');
        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getColumnDimension('B')->setWidth(42);
        $sheet->getStyle('A1:A24')->getFont()->setBold(true);
        $filename = 'slip-gaji-'.Str::slug($payroll->full_name).'-'.$payroll->period_year.'-'.str_pad((string) $payroll->period_month, 2, '0', STR_PAD_LEFT).'.xlsx';

        return response()->streamDownload(
            static function () use ($spreadsheet): void {
                (new Xlsx($spreadsheet))->save('php://output');
                $spreadsheet->disconnectWorksheets();
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function store(
        Request $request,
        string $module,
        FingerprintFileParser $parser,
        AttendancePolicyService $policy,
        KpiImportService $kpiImport,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse {
        $this->authorizeModule($request, $module);
        if ($module === 'payroll') {
            if ($request->filled('payroll_id')) {
                return $this->updatePayroll($request, $policy);
            }
            if ($request->input('request_type') === 'kpi_import') {
                return $this->importKpi($request, $kpiImport);
            }
        }
        if ($module === 'payroll-bonuses') {
            return $this->saveEmployeeBonus($request);
        }
        if ($module === 'schedules' && $request->input('schedule_action') === 'submit-month') {
            return $this->submitStaffScheduleMonth($request, $emailNotifications);
        }
        if ($module === 'schedules' && $request->input('schedule_action') === 'submit-week') {
            return $this->submitStaffScheduleWeek($request, $emailNotifications);
        }

        return match ($module) {
            'employees' => $this->createEmployee($request),
            'schedules' => $this->saveStaffSchedule($request),
            'leave' => $this->createLeaveRequest($request, $emailNotifications),
            'maintenance' => $this->createMaintenance($request, $emailNotifications),
            'briefings' => $this->createBriefing($request, $emailNotifications),
            'spv-schedule' => $this->saveSpvSchedule($request),
            'spv-assignments' => match ($request->input('account_action')) {
                'create' => $this->createSupervisorAccount($request),
                'update' => $this->updateSupervisorAccount($request),
                default => $this->saveSpvOutletAssignments($request),
            },
            'attendance' => $request->input('request_type') === 'keyholder_tolerance'
                ? $this->saveKeyholderTolerance($request, $policy)
                : $this->importAttendance($request, $parser, $policy),
            'warnings' => $this->issueWarning($request, $policy, $emailNotifications),
            'payroll' => $this->generatePayroll($request, $policy),
            default => abort(404),
        };
    }

    public function previewAttendance(Request $request, FingerprintFileParser $parser): JsonResponse
    {
        abort_unless($request->user()->hasRole(User::ROLE_SUPERVISOR, User::ROLE_ADMIN), 403);
        $validated = $request->validate([
            'file' => 'required|file|max:20480|extensions:csv,txt,xls,xlsx',
            'import_outlet_id' => [
                'required',
                'string',
                'exists:outlets,id',
                Rule::in($this->scheduleOutletIds($request->user())),
            ],
            'period_month' => 'required|integer|between:1,12',
            'period_year' => 'required|integer|between:2020,2100',
        ]);
        $employees = Employee::query()
            ->where(fn ($query) => $query
                ->where('outlet_id', $validated['import_outlet_id'])
                ->orWhereNull('outlet_id'))
            ->get(['id', 'employee_number', 'fingerprint_id', 'full_name', 'outlet_id']);
        $employeesInOtherOutlets = Employee::query()
            ->whereNotNull('outlet_id')
            ->where('outlet_id', '!=', $validated['import_outlet_id'])
            ->get(['id', 'employee_number', 'fingerprint_id', 'full_name', 'outlet_id']);
        $punches = $parser->parse(
            $request->file('file'),
            (int) $validated['period_month'],
            (int) $validated['period_year'],
        );
        $previewEmployees = $employees->keyBy('id');
        foreach ($punches as $punch) {
            $identifier = $punch['fingerprint_id'];
            $employeeName = trim($punch['employee_name'] ?? '');
            if ($employeeName === '' || $this->resolveAttendanceEmployee($employees, $identifier, $employeeName)) {
                continue;
            }

            $normalizedName = $this->normalizeAttendanceName($employeeName, $identifier);
            if ($normalizedName === '') {
                continue;
            }
            if ($employeesInOtherOutlets->contains(
                fn (Employee $employee) => $this->normalizeAttendanceName($employee->full_name, $identifier) === $normalizedName,
            )) {
                continue;
            }

            $previewId = 'preview:'.sha1($normalizedName);
            if (! $previewEmployees->has($previewId)) {
                $previewEmployees->put($previewId, [
                    'id' => $previewId,
                    'employee_number' => null,
                    'fingerprint_id' => null,
                    'full_name' => $employeeName,
                    'outlet_id' => $validated['import_outlet_id'],
                    'pending_import' => true,
                ]);
            }
        }
        $employees = $previewEmployees->values();
        $periodStart = Carbon::create((int) $validated['period_year'], (int) $validated['period_month'], 1)
            ->subMonth()->day(26)->toDateString();
        $periodEnd = Carbon::create((int) $validated['period_year'], (int) $validated['period_month'], 25)
            ->toDateString();
        $schedules = $employees->isEmpty()
            ? []
            : DB::table('staff_schedules')
                ->whereIn('employee_id', $employees->pluck('id'))
                ->where('approval_status', 'approved')
                ->whereBetween('work_date', [$periodStart, $periodEnd])
                ->get(['employee_id', 'work_date', 'shift_code'])
                ->mapWithKeys(fn ($schedule) => [
                    $schedule->employee_id.'|'.$schedule->work_date => $schedule->shift_code,
                ])
                ->all();

        return response()->json([
            'punches' => $punches,
            'employees' => $employees,
            'schedules' => $schedules,
            'outlet_code' => Outlet::whereKey($validated['import_outlet_id'])->value('code'),
        ]);
    }

    private function saveKeyholderTolerance(Request $request, AttendancePolicyService $policy): RedirectResponse
    {
        abort_unless($request->user()->hasRole(User::ROLE_SUPERVISOR, User::ROLE_ADMIN), 403);
        $validated = $request->validate([
            'tolerance_action' => ['required', Rule::in(['save', 'delete'])],
            'tolerance_outlet_id' => [
                'required',
                'string',
                'exists:outlets,id',
                Rule::in($this->scheduleOutletIds($request->user())),
            ],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'manual_punch_time' => ['nullable', 'date_format:H:i'],
        ]);
        $workDate = Carbon::parse($validated['work_date']);
        $payrollPeriod = $workDate->day >= 26
            ? $workDate->copy()->addMonthNoOverflow()
            : $workDate;
        if (DB::table('payrolls')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->where('employees.outlet_id', $validated['tolerance_outlet_id'])
            ->where('payrolls.period_month', $payrollPeriod->month)
            ->where('payrolls.period_year', $payrollPeriod->year)
            ->whereIn('payrolls.status', ['approved', 'paid'])
            ->exists()) {
            return back()->withErrors([
                'work_date' => 'Toleransi tidak dapat diubah karena payroll periode tanggal ini sudah disetujui atau dibayar.',
            ])->withInput();
        }
        $query = DB::table('attendance_keyholder_tolerances')
            ->where('outlet_id', $validated['tolerance_outlet_id'])
            ->where('work_date', $validated['work_date']);

        if ($validated['tolerance_action'] === 'delete') {
            $query->delete();
            $this->recalculateKeyholderToleranceForDate(
                $validated['tolerance_outlet_id'],
                $validated['work_date'],
                $request->user(),
                $policy,
            );

            return back()->with('success', 'Opsi toleransi juru kunci dihapus.');
        }

        $existing = $query->first();
        $values = [
            'manual_punch_time' => $validated['manual_punch_time'] ?: null,
            'configured_by' => $request->user()->id,
            'updated_at' => now(),
        ];
        if ($existing) {
            $query->update($values);
        } else {
            DB::table('attendance_keyholder_tolerances')->insert([
                'id' => (string) Str::uuid(),
                'outlet_id' => $validated['tolerance_outlet_id'],
                'work_date' => $validated['work_date'],
                ...$values,
                'created_at' => now(),
            ]);
        }
        $this->recalculateKeyholderToleranceForDate(
            $validated['tolerance_outlet_id'],
            $validated['work_date'],
            $request->user(),
            $policy,
        );

        return back()->with('success', 'Opsi toleransi juru kunci tersimpan.');
    }

    private function saveEmployeeBonus(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'uuid', Rule::exists('employees', 'id')],
            'default_bonus' => 'required|integer|min:0|max:1000000000',
            'period_bonus' => 'nullable|integer|min:0|max:1000000000',
            'clear_period_bonus' => 'sometimes|boolean',
            'period_month' => 'required|integer|between:1,12',
            'period_year' => 'required|integer|between:2020,2100',
        ]);
        $employee = $this->employeesFor($request->user())->whereKey($validated['employee_id'])->firstOrFail();
        $periodMonth = (int) $validated['period_month'];
        $periodYear = (int) $validated['period_year'];
        DB::transaction(function () use ($validated, $employee, $periodMonth, $periodYear, $request) {
            $existingPayroll = DB::table('payrolls')
                ->where('employee_id', $employee->id)
                ->where('period_month', $periodMonth)
                ->where('period_year', $periodYear)
                ->lockForUpdate()
                ->first();
            $existingOverride = DB::table('employee_bonus_periods')
                ->where('employee_id', $employee->id)
                ->where('period_month', $periodMonth)
                ->where('period_year', $periodYear)
                ->lockForUpdate()
                ->value('amount');
            $periodBonusChanges = ($request->boolean('clear_period_bonus') && $existingOverride !== null)
                || ($request->filled('period_bonus')
                    && ($existingOverride === null || (int) $request->input('period_bonus') !== (int) $existingOverride));
            if ($existingPayroll && in_array($existingPayroll->status, ['approved', 'paid'], true) && $periodBonusChanges) {
                throw ValidationException::withMessages([
                    'period_bonus' => 'Bonus periode tidak dapat diubah karena payroll sudah disetujui atau dibayar.',
                ]);
            }

            Employee::whereKey($employee->id)->update([
                'default_bonus' => $validated['default_bonus'],
                'updated_at' => now(),
            ]);

            $periodBonusQuery = DB::table('employee_bonus_periods')
                ->where('employee_id', $employee->id)
                ->where('period_month', $periodMonth)
                ->where('period_year', $periodYear);
            if ($request->boolean('clear_period_bonus')) {
                $periodBonusQuery->delete();
            } elseif ($request->filled('period_bonus')) {
                $values = [
                    'amount' => $validated['period_bonus'],
                    'updated_by' => $request->user()->id,
                    'updated_at' => now(),
                ];
                if ($periodBonusQuery->exists()) {
                    $periodBonusQuery->update($values);
                } else {
                    $periodBonusQuery->insert([
                        'id' => (string) Str::uuid(),
                        'employee_id' => $employee->id,
                        'period_month' => $periodMonth,
                        'period_year' => $periodYear,
                        ...$values,
                        'created_at' => now(),
                    ]);
                }
            }

            if ($existingPayroll && $existingPayroll->status === 'draft') {
                $periodBonus = $periodBonusQuery->value('amount');
                $bonus = $periodBonus !== null
                    ? (int) $periodBonus
                    : (($existingPayroll->bonus_manual ?? false)
                        ? (int) $existingPayroll->bonus
                        : (int) $validated['default_bonus']);
                $periodStart = Carbon::create($periodYear, $periodMonth, 1)->toDateString();
                $periodEnd = Carbon::create($periodYear, $periodMonth, 25)->toDateString();
                $bonusHeld = DB::table('warning_letters')
                    ->where('employee_id', $employee->id)
                    ->where('status', 'issued')
                    ->whereDate('issued_at', '<=', $periodEnd)
                    ->whereDate('expires_at', '>=', $periodStart)
                    ->exists();
                $previousPayableBonus = $bonusHeld ? 0 : (int) $existingPayroll->bonus;
                $newPayableBonus = $bonusHeld ? 0 : $bonus;
                $gross = max(0, (int) $existingPayroll->gross_total - $previousPayableBonus + $newPayableBonus);
                DB::table('payrolls')->where('id', $existingPayroll->id)->update([
                    'bonus' => $bonus,
                    'gross_total' => $gross,
                    'net_total' => max(0, $gross - (int) $existingPayroll->deduction_total),
                    'updated_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Bonus default dan bonus periode berhasil disimpan.');
    }

    private function updateAttendanceManually(
        Request $request,
        string $id,
        AttendancePolicyService $policy,
    ): RedirectResponse {
        abort_unless($request->user()->role === User::ROLE_SUPERVISOR, 403);
        $input = $request->validate([
            'punch_in' => 'nullable|date_format:H:i',
            'punch_out' => 'nullable|date_format:H:i',
            'work_hours' => 'required|numeric|min:0|max:24',
            'late_minutes' => 'required|integer|min:0|max:1440',
            'absence_status' => ['required', Rule::in(['present', 'forgot_finger'])],
            'adjustment_reason' => 'required|string|max:2000',
        ]);
        $log = DB::table('attendance_logs')->where('id', $id)->first();
        abort_unless($log, 404);
        $employee = $this->employeesFor($request->user())->whereKey($log->employee_id)->firstOrFail();
        $date = Carbon::parse($log->work_date);
        $payrollPeriod = $date->day >= 26 ? $date->copy()->addMonthNoOverflow() : $date;
        DB::transaction(function () use ($request, $id, $input, $employee, $payrollPeriod) {
            $lockedPayroll = DB::table('payrolls')
                ->where('employee_id', $employee->id)
                ->where('period_month', $payrollPeriod->month)
                ->where('period_year', $payrollPeriod->year)
                ->lockForUpdate()
                ->first();
            if ($lockedPayroll && in_array($lockedPayroll->status, ['approved', 'paid'], true)) {
                throw ValidationException::withMessages([
                    'adjustment_reason' => 'Presensi tidak dapat dikoreksi karena payroll periode terkait sudah disetujui atau dibayar.',
                ]);
            }
            $lockedLog = DB::table('attendance_logs')->where('id', $id)->lockForUpdate()->first();
            abort_unless($lockedLog, 404);
            $times = collect(json_decode($lockedLog->punches, true, flags: JSON_THROW_ON_ERROR))
                ->map(fn ($time) => substr((string) $time, 0, 8))
                ->filter()
                ->values();
            if ($input['punch_in'] !== null) {
                if ($times->isEmpty()) {
                    $times->push($input['punch_in'].':00');
                } else {
                    $times->put(0, $input['punch_in'].':00');
                }
            }
            if ($input['punch_out'] !== null) {
                if ($times->isEmpty()) {
                    $times->push($input['punch_out'].':00');
                } elseif ($times->count() === 1) {
                    $times->push($input['punch_out'].':00');
                } else {
                    $times->put($times->count() - 1, $input['punch_out'].':00');
                }
            }
            $times = $times->sort()->values();
            $before = [
                'punches' => json_decode($lockedLog->punches, true, flags: JSON_THROW_ON_ERROR),
                'finger_count' => (int) $lockedLog->finger_count,
                'work_hours' => (float) $lockedLog->work_hours,
                'late_minutes' => (int) $lockedLog->late_minutes,
                'absence_status' => $lockedLog->absence_status,
            ];
            $after = [
                'punches' => $times->all(),
                'finger_count' => $times->count(),
                'work_hours' => (float) $input['work_hours'],
                'late_minutes' => (int) $input['late_minutes'],
                'absence_status' => $input['absence_status'],
            ];
            DB::table('attendance_logs')->where('id', $id)->update([
                'punches' => json_encode($after['punches'], JSON_THROW_ON_ERROR),
                'finger_count' => $after['finger_count'],
                'work_hours' => $after['work_hours'],
                'late_minutes' => $after['late_minutes'],
                'absence_status' => $after['absence_status'],
                'warning_suggestion' => $after['late_minutes'] > 30 ? 'SP1' : null,
                'manual_adjusted_at' => now(),
                'manual_adjusted_by' => $request->user()->id,
                'manual_adjustment_reason' => $input['adjustment_reason'],
                'updated_at' => now(),
            ]);
            DB::table('attendance_log_adjustments')->insert([
                'id' => (string) Str::uuid(),
                'attendance_log_id' => $id,
                'changed_by' => $request->user()->id,
                'reason' => $input['adjustment_reason'],
                'before_values' => json_encode($before, JSON_THROW_ON_ERROR),
                'after_values' => json_encode($after, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
        $this->resynchronizeDraftPayrollsForEmployee(
            $employee->id,
            $request->user()->id,
            $policy,
            $this->scheduleOutletIds($request->user()),
        );

        return back()->with('success', 'Koreksi presensi tersimpan dan draft payroll dihitung ulang.');
    }

    public function action(
        Request $request,
        string $module,
        string $id,
        AttendancePolicyService $policy,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $this->authorizeModule($request, $module);
        abort_if($module === 'leave', 403);
        $validated = $request->validate([
            'action' => 'required|in:approve,reject,complete,update-progress,issue,reject-warning,upload-signed-form,edit-issued,edit-pending,delete-pending,request-issued-change,edit-warning-change,cancel-warning-change,approve-warning-change,reject-warning-change,mark-paid,update,delete,verify-work-shift,manual-correction,deactivate-user,activate-user',
        ]);
        $userId = $request->user()->id;
        $emailSent = null;

        if ($module === 'spv-assignments' && in_array($validated['action'], ['deactivate-user', 'activate-user'], true)) {
            $supervisor = User::query()->whereKey($id)->where('role', User::ROLE_SUPERVISOR)->firstOrFail();
            $active = $validated['action'] === 'activate-user';
            $supervisor->forceFill(['is_active' => $active])->save();

            return back()->with(
                'success',
                $active ? 'Akun SPV berhasil diaktifkan.' : 'Akun SPV dinonaktifkan. Riwayat dan penugasan tetap tersimpan.',
            );
        }

        if ($module === 'attendance' && $validated['action'] === 'manual-correction') {
            return $this->updateAttendanceManually($request, $id, $policy);
        }

        if ($module === 'attendance' && $validated['action'] === 'verify-work-shift') {
            abort_unless($request->user()->role === User::ROLE_SUPERVISOR, 403);
            $input = $request->validate([
                'verified_shift_code' => ['required', Rule::in(['1', '2', 'MIDDLE'])],
            ]);
            $employeeId = DB::table('attendance_logs')->where('id', $id)->value('employee_id');
            abort_unless($employeeId, 404);
            $employee = $this->employeesFor($request->user())->whereKey($employeeId)->firstOrFail();
            $log = DB::table('attendance_logs')->where('id', $id)->first();
            $times = collect(json_decode($log->punches, true, flags: JSON_THROW_ON_ERROR))
                ->map(fn ($time) => substr((string) $time, 0, 8))
                ->filter()
                ->sort()
                ->values();
            $this->rejectOperationIf(
                $times->count() < 2,
                'Shift aktual tidak dapat dikonfirmasi tanpa minimal dua data fingerprint.',
            );

            $start = $this->shiftStart($input['verified_shift_code'], $employee->outlet_id);
            $this->rejectOperationIf(! $start, 'Jam mulai shift aktual tidak tersedia untuk outlet ini.');
            $lateMinutes = $this->minutesAfterShiftStart($log->work_date, $start, $times->first());
            $keyholderRule = DB::table('attendance_keyholder_tolerances')
                ->where('outlet_id', $employee->outlet_id)
                ->where('work_date', $log->work_date)
                ->first();
            $keyholderPunch = $keyholderRule
                ? $this->keyholderPunchForDate($employee->outlet_id, $log->work_date, $keyholderRule)
                : null;
            $keyholderGraceApplied = $keyholderRule !== null
                && $input['verified_shift_code'] === '1'
                && $keyholderPunch !== null
                && $this->minutesAfterShiftStart($log->work_date, '06:30', $keyholderPunch) > 0
                && (! $log->exception_confirmed || $log->exception_type === 'keyholder_delay');
            $manualKeyholderDelay = $keyholderGraceApplied && $keyholderRule->manual_punch_time !== null;
            $openingClauPunch = $keyholderGraceApplied ? null : $this->openingClauPunch($employee, $log->work_date);
            $openingGraceApplied = $keyholderGraceApplied || (
                $this->isAufa($employee)
                && $input['verified_shift_code'] === '1'
                && $openingClauPunch !== null
            );
            if ($keyholderGraceApplied) {
                $lateMinutes = $policy->keyholderLateMinutes($times->first());
            } elseif ($openingGraceApplied) {
                $lateMinutes = $this->lateMinutesAfterOpeningGrace(
                    $log->work_date,
                    $start,
                    $times->first(),
                    $openingClauPunch,
                );
            }
            if ($manualKeyholderDelay) {
                $lateMinutes = 0;
            }

            $updates = [
                'verified_shift_code' => $input['verified_shift_code'],
                'verified_shift_by' => $userId,
                'verified_shift_at' => now(),
                'late_minutes' => $lateMinutes,
                'warning_suggestion' => ! $log->exception_confirmed && $lateMinutes > 30 ? 'SP1' : null,
                'updated_at' => now(),
            ];
            if ($openingGraceApplied && ! $log->exception_confirmed) {
                $updates += [
                        'exception_type' => $keyholderGraceApplied ? 'keyholder_delay' : 'opening_delay',
                    'exception_confirmed' => $lateMinutes === 0,
                    'exception_confirmed_by' => null,
                    'exception_evidence_path' => null,
                ];
            }
            DB::table('attendance_logs')->where('id', $id)->update($updates);
            $this->resynchronizeDraftPayrollsForEmployee(
                $employee->id,
                $userId,
                $policy,
                $request->user()->role === User::ROLE_SUPERVISOR
                    ? $this->scheduleOutletIds($request->user())
                    : null,
            );

            return back()->with('success', 'Shift aktual dikonfirmasi dari data fingerprint; lembur dan keterlambatan draft payroll dihitung ulang.');
        }

        if ($module === 'spv-schedule' && in_array($validated['action'], ['update', 'delete'], true)) {
            $scheduleQuery = DB::table('spv_schedules')->where('id', $id);
            if (! $request->user()->isAdmin()) {
                $scheduleQuery->where('user_id', $userId);
            }
            $schedule = $scheduleQuery->first();
            abort_unless($schedule, 404);

            if ($validated['action'] === 'delete') {
                DB::table('spv_schedules')->where('id', $id)->delete();

                return back()->with('success', 'Jadwal berhasil dihapus.');
            }

            $scheduleOwner = User::findOrFail($schedule->user_id);
            $input = $this->validateSpvScheduleFields($request, $id, $scheduleOwner);
            $this->updateSpvSchedule($request, $id, $input, $schedule->user_id);

            return back()->with('success', 'Jadwal berhasil diperbarui.');
        }

        if ($module === 'employees' && $validated['action'] === 'delete') {
            abort_unless($request->user()->isAdmin(), 403);
            $employee = $this->employeesFor($request->user())->whereKey($id)->firstOrFail();
            $hasHistory = collect([
                'staff_schedules',
                'leave_requests',
                'attendance_exceptions',
                'attendance_logs',
                'warning_letters',
                'payrolls',
            ])->contains(fn ($table) => DB::table($table)->where('employee_id', $employee->id)->exists());
            $this->rejectOperationIf(
                $hasHistory,
                'Data staf memiliki riwayat operasional. Ubah status menjadi resign agar riwayat tetap tersimpan.',
            );

            DB::transaction(function () use ($employee) {
                if ($employee->user) {
                    $employee->user->update([
                        'role' => User::ROLE_USER,
                        'is_active' => false,
                    ]);
                }
                $employee->delete();
            });

            return back()->with('success', 'Data staf berhasil dihapus.');
        }

        if ($module === 'employees' && $validated['action'] === 'update') {
            $employee = $this->employeesFor($request->user())->whereKey($id)->firstOrFail();
            $supervisor = $request->user()->role === User::ROLE_SUPERVISOR;
            $manager = $request->user()->role === User::ROLE_MANAGER;
            $leader = $request->user()->role === User::ROLE_LEADER;
            $assignableStatuses = $supervisor
                ? [Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT, Employee::STATUS_RESIGNED]
                : Employee::STATUSES;
            $selectedUserId = $request->user()->isAdmin()
                ? $request->input('user_id')
                : $employee->user_id;
            $createsLeaderAccount = $request->input('position') === 'leader' && ! $selectedUserId;
            $accountEmailRules = ['nullable', 'email', 'max:255'];
            $accountEmailRules[] = $selectedUserId
                ? Rule::unique('users', 'email')->ignore($selectedUserId)
                : 'unique:users,email';
            $input = $request->validate([
                'full_name' => 'required|string|max:255',
                'employee_number' => ['nullable', 'string', 'max:64', Rule::unique('employees', 'employee_number')->ignore($employee->id)],
                'fingerprint_id' => ['nullable', 'string', 'max:64', Rule::unique('employees', 'fingerprint_id')->ignore($employee->id)],
                'position' => [
                    $leader ? Rule::prohibitedIf(true) : ($supervisor ? 'required' : 'nullable'),
                    'string',
                    'max:120',
                    Rule::in($supervisor
                        ? ['crew', 'leader']
                        : array_unique([...Employee::POSITION_OPTIONS, $employee->position])),
                ],
                'employment_status' => ['required', Rule::in($assignableStatuses)],
                'daily_base_salary' => 'required|integer|min:0',
                'bank_name' => 'nullable|string|max:120',
                'bank_account_number' => 'nullable|string|max:64',
                'bank_account_holder' => 'nullable|string|max:255',
                ...($request->user()->isAdmin() ? [
                    'user_id' => [
                        'nullable',
                        'uuid',
                        Rule::exists('users', 'id')->where(function ($query) use ($employee) {
                            $query->where('role', User::ROLE_USER);
                            if ($employee->user_id) {
                                $query->orWhere('id', $employee->user_id);
                            }
                        }),
                        Rule::unique('employees', 'user_id')->ignore($employee->id),
                    ],
                ] : []),
                'account_email' => [
                    Rule::requiredIf($createsLeaderAccount),
                    ...$accountEmailRules,
                ],
                'account_password' => [
                    Rule::requiredIf($createsLeaderAccount),
                    'nullable',
                    'string',
                    'min:8',
                ],
                ...($request->user()->isAdmin() || $manager ? [
                    'outlet_id' => [
                        'nullable',
                        Rule::requiredIf($request->input('employment_status') !== Employee::STATUS_PENDING_ASSIGNMENT),
                        'string',
                        'exists:outlets,id',
                    ],
                    'division_id' => [
                        'nullable',
                        Rule::requiredIf($request->input('employment_status') !== Employee::STATUS_PENDING_ASSIGNMENT),
                        'uuid',
                        'exists:divisions,id',
                    ],
                ] : ($supervisor ? [
                    'outlet_id' => ['required', 'string', Rule::in($this->scheduleOutletIds($request->user()))],
                    'division_id' => ['required', 'uuid', 'exists:divisions,id'],
                ] : [])),
            ]);
            $input['position'] = $leader ? $employee->position : ($input['position'] ?? $employee->position);
            $input['resigned_at'] = $input['employment_status'] === Employee::STATUS_RESIGNED
                ? ($employee->resigned_at ?? now()->toDateString())
                : null;
            DB::transaction(function () use ($employee, $input, $request) {
                $userId = $request->user()->isAdmin()
                    ? ($input['user_id'] ?? null)
                    : $employee->user_id;
                $this->saveEmployeeWithLogin($employee, $input, $userId);
            });
        } elseif ($module === 'maintenance' && $validated['action'] === 'complete') {
            $form = DB::table('maintenance_forms')->where('id', $id)->first();
            abort_unless($form, 404);
            $this->assertLeaderRecordScope($request->user(), $form->outlet_id, $form->division_id);
            DB::table('maintenance_forms')->where('id', $id)->update(['progress' => 'completed', 'updated_at' => now()]);
            $emailSent = $emailNotifications->sendWorkflowNotification(
                $this->supervisorsForOutlet($form->outlet_id),
                'maintenance_completed',
                'Laporan maintenance ditandai selesai',
                $request->user()->name.' memperbarui progres maintenance menjadi selesai.',
                route('hr.operations.index', ['module' => 'maintenance']),
                'Lihat laporan maintenance',
                [
                    'Nama item' => $form->item_name,
                    'Tanggal laporan' => Carbon::parse($form->reported_at)->format('d/m/Y'),
                ],
                ['maintenance_id' => $form->id],
            );
        } elseif (in_array($module, ['briefings', 'approvals'], true) && $validated['action'] === 'update-progress') {
            if ($module === 'briefings') {
                abort_unless($request->user()->hasRole(User::ROLE_LEADER, User::ROLE_ADMIN), 403);
            } else {
                abort_unless($request->user()->hasRole(User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN), 403);
                $request->validate(['type' => ['required', Rule::in(['briefing_points'])]]);
            }
            $briefing = DB::table('briefing_points')->where('id', $id)->first();
            abort_unless($briefing, 404);
            if ($module === 'briefings') {
                $this->assertLeaderRecordScope($request->user(), $briefing->outlet_id, $briefing->division_id);
            } elseif ($request->user()->role === User::ROLE_SUPERVISOR) {
                abort_unless(in_array($briefing->outlet_id, $this->scheduleOutletIds($request->user()), true), 403);
            }
            $input = $request->validate([
                'item_id' => ['required', 'uuid', Rule::exists('briefing_checklist_items', 'id')->where('briefing_id', $id)],
                'is_completed' => 'required|boolean',
                'progress_note' => 'nullable|string|max:5000',
            ]);
            DB::table('briefing_checklist_items')->where('id', $input['item_id'])->update([
                'is_completed' => $input['is_completed'],
                'progress_note' => $input['progress_note'] ?? null,
                'updated_at' => now(),
            ]);
            $completedCount = DB::table('briefing_checklist_items')
                ->where('briefing_id', $id)
                ->where('is_completed', true)
                ->count();
            $totalCount = DB::table('briefing_checklist_items')->where('briefing_id', $id)->count();
            DB::table('briefing_points')->where('id', $id)->update([
                'leader_progress' => "{$completedCount}/{$totalCount} poin selesai",
                'updated_at' => now(),
            ]);
        } elseif ($module === 'approvals') {
            $table = $request->string('type')->toString();
            $decisionNote = $request->validate([
                'decision_note' => [
                    Rule::requiredIf($validated['action'] === 'reject'),
                    'nullable',
                    'string',
                    'max:2000',
                ],
            ])['decision_note'] ?? null;
            if ($table === 'staff_schedule_submissions') {
                abort_unless($request->user()->hasRole(User::ROLE_SUPERVISOR, User::ROLE_MANAGER, User::ROLE_ADMIN), 403);
                $submission = DB::table($table)->where('id', $id)->where('status', 'pending')->first();
                abort_unless($submission, 404);
                if ($request->user()->role === User::ROLE_SUPERVISOR) {
                    abort_unless(in_array($submission->outlet_id, $this->scheduleOutletIds($request->user()), true), 403);
                }

                $status = $validated['action'] === 'approve' ? 'approved' : 'rejected';
                DB::transaction(function () use ($submission, $status, $userId, $decisionNote) {
                    $scheduleCount = DB::table('staff_schedules')
                        ->where('submission_id', $submission->id)
                        ->where('approval_status', 'pending')
                        ->update([
                            'approval_status' => $status,
                            'updated_at' => now(),
                        ]);
                    $this->rejectOperationIf(
                        $scheduleCount === 0,
                        'Pengajuan ini tidak lagi memiliki jadwal yang menunggu persetujuan.',
                    );
                    DB::table('staff_schedule_submissions')
                        ->where('id', $submission->id)
                        ->where('status', 'pending')
                        ->update([
                            'status' => $status,
                            'decided_by' => $userId,
                            'decided_at' => now(),
                            'decision_note' => $status === 'rejected' ? $decisionNote : null,
                            'updated_at' => now(),
                        ]);
                });

                $outlet = Outlet::find($submission->outlet_id);
                $division = Division::find($submission->division_id);
                $emailSent = $emailNotifications->sendWorkflowNotification(
                    User::query()->whereKey($submission->submitted_by)->where('role', User::ROLE_LEADER)->get(),
                    'schedule_decided',
                    $status === 'approved' ? 'Jadwal disetujui' : 'Jadwal ditolak',
                    $status === 'approved'
                        ? 'Pengajuan jadwal Anda telah disetujui dan mulai berlaku.'
                        : 'Pengajuan jadwal Anda ditolak. Periksa catatan keputusan dan ajukan kembali setelah diperbaiki.',
                    route('hr.operations.index', [
                        'module' => 'schedules',
                        'month' => $submission->period_month,
                        'year' => $submission->period_year,
                    ]),
                    'Lihat jadwal',
                    [
                        'Outlet' => $outlet?->name ?? $submission->outlet_id,
                        'Divisi' => $division?->name ?? $submission->division_id,
                        'Status' => $status === 'approved' ? 'Disetujui' : 'Ditolak',
                        'Catatan SPV' => $decisionNote ?: 'Tidak ada catatan.',
                    ],
                    ['submission_id' => $submission->id],
                );
                $message = $status === 'approved'
                    ? 'Jadwal bulanan disetujui dan mulai berlaku.'
                    : 'Pengajuan jadwal ditolak. Leader dapat memperbaiki lalu mengajukan ulang.';

                return $this->withEmailWarning(back()->with('success', $message), $emailSent);
            }
            $this->rejectOperationIf(
                ! in_array($table, ['attendance_exceptions', 'leave_requests', 'maintenance_forms', 'briefing_points'], true),
                'Jenis approval tidak dikenal.',
            );
            if ($request->user()->role === User::ROLE_SUPERVISOR) {
                $recordOutletId = in_array($table, ['maintenance_forms', 'briefing_points'], true)
                    ? DB::table($table)->where('id', $id)->value('outlet_id')
                    : DB::table($table)
                        ->join('employees', 'employees.id', '=', $table.'.employee_id')
                        ->where($table.'.id', $id)
                        ->value('employees.outlet_id');
                abort_unless($recordOutletId && in_array($recordOutletId, $this->scheduleOutletIds($request->user()), true), 403);
            }
            if ($table === 'attendance_exceptions') {
                $exception = DB::table($table)->where('id', $id)->where('status', 'pending')->first();
                abort_unless($exception, 404);
                $employee = Employee::findOrFail($exception->employee_id);
                $schedule = DB::table('staff_schedules')
                    ->where('employee_id', $employee->id)
                    ->where('work_date', $exception->work_date)
                    ->where('approval_status', 'approved')
                    ->first();
                $start = $this->shiftStart($schedule?->shift_code, $employee->outlet_id);
                $this->rejectOperationIf($validated['action'] === 'approve' && (
                    ! $start || now()->greaterThanOrEqualTo(Carbon::parse($exception->work_date.' '.$start))
                ), 'Pengecualian hanya dapat disetujui sebelum shift dimulai dan setelah jadwal tercatat.');
                $statusColumn = 'status';
                $byColumn = 'decided_by';
                $notificationEmployee = $employee;
            } elseif ($table === 'leave_requests') {
                abort_unless($request->user()->role === User::ROLE_SUPERVISOR, 403);
                $leaveRequest = DB::table($table)->where('id', $id)->where('status', 'pending')->first();
                abort_unless($leaveRequest, 404);
                $employee = Employee::findOrFail($leaveRequest->employee_id);
                if ($validated['action'] === 'approve') {
                    $this->rejectOperationIf(
                        DB::table('staff_schedules')->where('employee_id', $employee->id)->where('work_date', $leaveRequest->requested_date)->exists(),
                        'Tanggal pengajuan sudah memiliki jadwal. Periksa dan sesuaikan jadwal sebelum menyetujui.',
                    );
                    $this->rejectOperationIf(
                        $leaveRequest->request_type === 'off'
                            && $this->offDaysReserved($employee->id, $leaveRequest->requested_date, $leaveRequest->id) >= 4,
                        'Jatah empat hari OFF bulanan sudah habis.',
                    );
                    if ($leaveRequest->request_type === 'contract_leave') {
                        $this->assertContractLeaveCanBeApproved($leaveRequest, $employee);
                    }
                    DB::table('staff_schedules')->updateOrInsert(
                        ['employee_id' => $employee->id, 'work_date' => $leaveRequest->requested_date],
                        [
                            'id' => (string) Str::uuid(),
                            'shift_code' => $leaveRequest->request_type === 'contract_leave' ? 'CUTI' : 'IZIN',
                            'warehouse_duty' => false,
                            'notes' => 'Pengajuan libur disetujui.',
                            'created_by' => $userId,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ],
                    );
                }
                DB::table($table)->where('id', $id)->where('status', 'pending')->update([
                    'status' => $validated['action'] === 'approve' ? 'approved' : 'rejected',
                    'decided_by' => $userId,
                    'decided_at' => now(),
                    'decision_note' => $validated['action'] === 'reject' ? $decisionNote : null,
                    'updated_at' => now(),
                ]);

                $emailSent = $this->sendEmployeeWorkflowNotification(
                    $emailNotifications,
                    $employee,
                    'leave_decided',
                    $validated['action'] === 'approve' ? 'Pengajuan izin disetujui' : 'Pengajuan izin ditolak',
                    $validated['action'] === 'approve'
                        ? 'Pengajuan izin/libur Anda telah disetujui.'
                        : 'Pengajuan izin/libur Anda ditolak.',
                    route('hr.operations.index', ['module' => 'leave']),
                    [
                        'Tanggal' => Carbon::parse($leaveRequest->requested_date)->format('d/m/Y'),
                        'Jenis' => $leaveRequest->request_type === 'contract_leave' ? 'Cuti kontrak' : 'Hari libur',
                        'Catatan SPV' => $validated['action'] === 'reject' ? ($decisionNote ?: 'Tidak ada catatan.') : 'Disetujui',
                    ],
                    ['leave_request_id' => $leaveRequest->id],
                );

                return $this->withEmailWarning(back()->with('success', 'Perubahan berhasil disimpan.'), $emailSent);
            } elseif (in_array($table, ['maintenance_forms', 'briefing_points'], true)) {
                $statusColumn = 'approval_status';
                $byColumn = 'approved_by';
            }
            $status = $validated['action'] === 'approve' ? 'approved' : 'rejected';
            $timeColumn = $table === 'attendance_exceptions' ? 'decided_at' : 'approved_at';
            DB::table($table)->where('id', $id)->where($statusColumn, 'pending')->update([
                $statusColumn => $status,
                $byColumn => $userId,
                $timeColumn => now(),
                'decision_note' => $status === 'rejected' ? $decisionNote : null,
                'updated_at' => now(),
            ]);
            if ($table === 'attendance_exceptions') {
                $emailSent = $this->sendEmployeeWorkflowNotification(
                    $emailNotifications,
                    $notificationEmployee,
                    'attendance_exception_decided',
                    $status === 'approved' ? 'Pengecualian presensi disetujui' : 'Pengecualian presensi ditolak',
                    $status === 'approved'
                        ? 'Permohonan pengecualian presensi Anda telah disetujui.'
                        : 'Permohonan pengecualian presensi Anda ditolak.',
                    route('hr.operations.index', ['module' => 'leave']),
                    [
                        'Tanggal' => Carbon::parse($exception->work_date)->format('d/m/Y'),
                        'Catatan SPV' => $status === 'rejected' ? ($decisionNote ?: 'Tidak ada catatan.') : 'Disetujui',
                    ],
                    ['attendance_exception_id' => $exception->id],
                );
            } elseif (in_array($table, ['maintenance_forms', 'briefing_points'], true)) {
                $record = DB::table($table)->where('id', $id)->first();
                $outlet = Outlet::find($record->outlet_id);
                $division = Division::find($record->division_id);
                $isMaintenance = $table === 'maintenance_forms';
                $emailSent = $emailNotifications->sendWorkflowNotification(
                    User::query()->whereKey($record->created_by)->get(),
                    $isMaintenance ? 'maintenance_decided' : 'briefing_decided',
                    $isMaintenance
                        ? ($status === 'approved' ? 'Laporan maintenance disetujui' : 'Laporan maintenance ditolak')
                        : ($status === 'approved' ? 'Briefing disetujui' : 'Briefing ditolak'),
                    $isMaintenance
                        ? 'Keputusan SPV untuk laporan maintenance Anda sudah tersedia.'
                        : 'Keputusan SPV untuk pengajuan briefing Anda sudah tersedia.',
                    route('hr.operations.index', ['module' => $isMaintenance ? 'maintenance' : 'briefings']),
                    'Lihat detail',
                    [
                        'Outlet' => $outlet?->name ?? $record->outlet_id,
                        'Divisi' => $division?->name ?? $record->division_id,
                        'Status' => $status === 'approved' ? 'Disetujui' : 'Ditolak',
                        'Catatan SPV' => $status === 'rejected' ? ($decisionNote ?: 'Tidak ada catatan.') : 'Disetujui',
                    ],
                    ['record_id' => $record->id, 'record_type' => $table],
                );
            }
        } elseif ($module === 'warnings' && $validated['action'] === 'upload-signed-form') {
            $warning = DB::table('warning_letters')->where('id', $id)->where('status', 'issued')->first();
            abort_unless($warning, 404);
            $employee = $this->employeesFor($request->user())->whereKey($warning->employee_id)->firstOrFail();
            $request->validate(['signed_form' => 'required|file|mimes:jpg,jpeg,png,pdf|max:10240']);
            $path = $request->file('signed_form')->store('warning-letters', 'public');
            DB::table('warning_letters')->where('id', $id)->update([
                'signed_form_path' => $path,
                'updated_at' => now(),
            ]);
        } elseif ($module === 'warnings' && in_array($validated['action'], ['edit-pending', 'delete-pending'], true)) {
            abort_unless($request->user()->role === User::ROLE_SUPERVISOR, 403);
            $warning = DB::table('warning_letters')
                ->where('id', $id)
                ->where('status', 'pending')
                ->where('source', 'manual')
                ->where('created_by', $userId)
                ->first();
            abort_unless($warning, 404);
            $employee = $this->employeesFor($request->user())->whereKey($warning->employee_id)->firstOrFail();
            if ($validated['action'] === 'delete-pending') {
                DB::table('warning_letters')->where('id', $warning->id)->delete();

                return back()->with('success', 'Pengajuan SP berhasil dihapus.');
            }

            $input = $request->validate([
                'employee_id' => 'required|uuid',
                'reason_type' => ['required', Rule::in(['lateness', 'repeated_violation', 'theft', 'other'])],
                'reason' => 'required|string|max:5000',
                'issued_at' => 'required|date',
            ]);
            $newEmployee = $this->employeesFor($request->user())->whereKey($input['employee_id'])->firstOrFail();
            $issuedAt = Carbon::parse($input['issued_at'])->startOfDay();
            $level = DB::table('warning_letters')
                ->where('employee_id', $newEmployee->id)
                ->whereIn('status', ['issued', 'pending'])
                ->where('id', '!=', $warning->id)
                ->max('level');
            $level = $input['reason_type'] === 'theft' ? 3 : ((int) $level + 1);
            $this->rejectOperationIf($level > 3, 'Karyawan sudah mencapai batas maksimal SP3.');
            DB::table('warning_letters')->where('id', $warning->id)->update([
                'employee_id' => $newEmployee->id,
                'level' => $level,
                'reason_type' => $input['reason_type'],
                'reason' => $input['reason'],
                'issued_at' => $issuedAt->toDateString(),
                'expires_at' => $level === 3
                    ? $issuedAt->toDateString()
                    : $issuedAt->copy()->addMonthNoOverflow()->subDay()->toDateString(),
                'updated_at' => now(),
            ]);
        } elseif ($module === 'warnings' && $validated['action'] === 'request-issued-change') {
            abort_unless($request->user()->role === User::ROLE_SUPERVISOR, 403);
            $warning = DB::table('warning_letters')->where('id', $id)->where('status', 'issued')->first();
            abort_unless($warning, 404);
            $employee = $this->employeesFor($request->user())->whereKey($warning->employee_id)->firstOrFail();
            $requestType = $request->validate([
                'request_type' => ['required', Rule::in(['update', 'delete'])],
            ])['request_type'];
            $input = $requestType === 'update'
                ? $request->validate([
                    'reason_type' => ['required', Rule::in(['lateness', 'repeated_violation', 'theft', 'other', 'attendance', 'manual'])],
                    'reason' => 'required|string|max:5000',
                    'issued_at' => 'required|date',
                ])
                : [];
            if ($requestType === 'update') {
                $this->rejectOperationIf(
                    $input['reason_type'] === 'theft' && (int) $warning->level !== 3,
                    'Kategori pencurian/penggelapan hanya dapat digunakan pada SP3.',
                );
            }
            DB::transaction(function () use ($warning, $employee, $userId, $requestType, $input) {
                $lockedWarning = DB::table('warning_letters')
                    ->where('id', $warning->id)
                    ->where('status', 'issued')
                    ->lockForUpdate()
                    ->first();
                abort_unless($lockedWarning, 404);
                $this->rejectOperationIf(
                    DB::table('warning_letter_change_requests')
                        ->where('warning_letter_id', $lockedWarning->id)
                        ->where('status', 'pending')
                        ->exists(),
                    'SP ini sudah memiliki perubahan yang menunggu persetujuan Manajer.',
                );
                DB::table('warning_letter_change_requests')->insert([
                    'id' => (string) Str::uuid(),
                    'warning_letter_id' => $lockedWarning->id,
                    'employee_id' => $employee->id,
                    'requested_by' => $userId,
                    'request_type' => $requestType,
                    'reason_type' => $input['reason_type'] ?? null,
                    'reason' => $input['reason'] ?? null,
                    'issued_at' => isset($input['issued_at']) ? Carbon::parse($input['issued_at'])->toDateString() : null,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } elseif ($module === 'warnings' && $validated['action'] === 'cancel-warning-change') {
            abort_unless($request->user()->role === User::ROLE_SUPERVISOR, 403);
            $changeRequest = DB::table('warning_letter_change_requests')
                ->where('id', $id)
                ->where('requested_by', $userId)
                ->where('status', 'pending')
                ->first();
            abort_unless($changeRequest, 404);
            $this->employeesFor($request->user())->whereKey($changeRequest->employee_id)->firstOrFail();
            DB::table('warning_letter_change_requests')->where('id', $id)->delete();
        } elseif ($module === 'warnings' && $validated['action'] === 'edit-warning-change') {
            abort_unless($request->user()->role === User::ROLE_SUPERVISOR, 403);
            $changeRequest = DB::table('warning_letter_change_requests')
                ->where('id', $id)
                ->where('requested_by', $userId)
                ->where('request_type', 'update')
                ->where('status', 'pending')
                ->first();
            abort_unless($changeRequest, 404);
            $this->employeesFor($request->user())->whereKey($changeRequest->employee_id)->firstOrFail();
            $input = $request->validate([
                'reason_type' => ['required', Rule::in(['lateness', 'repeated_violation', 'theft', 'other', 'attendance', 'manual'])],
                'reason' => 'required|string|max:5000',
                'issued_at' => 'required|date',
            ]);
            $warning = DB::table('warning_letters')->where('id', $changeRequest->warning_letter_id)->where('status', 'issued')->first();
            abort_unless($warning, 404);
            $this->rejectOperationIf(
                $input['reason_type'] === 'theft' && (int) $warning->level !== 3,
                'Kategori pencurian/penggelapan hanya dapat digunakan pada SP3.',
            );
            DB::table('warning_letter_change_requests')->where('id', $changeRequest->id)->update([
                'reason_type' => $input['reason_type'],
                'reason' => $input['reason'],
                'issued_at' => Carbon::parse($input['issued_at'])->toDateString(),
                'updated_at' => now(),
            ]);
        } elseif ($module === 'warnings' && $validated['action'] === 'edit-issued') {
            abort_unless($request->user()->hasRole(User::ROLE_MANAGER, User::ROLE_ADMIN), 403);
            $input = $request->validate([
                'reason_type' => ['required', Rule::in(['lateness', 'repeated_violation', 'theft', 'other', 'attendance', 'manual'])],
                'reason' => 'required|string|max:5000',
                'issued_at' => 'required|date',
            ]);
            $issuedAt = Carbon::parse($input['issued_at'])->startOfDay();
            $employeeId = DB::transaction(function () use ($id, $input, $issuedAt, $request) {
                $warning = DB::table('warning_letters')
                    ->where('id', $id)
                    ->where('status', 'issued')
                    ->lockForUpdate()
                    ->first();
                abort_unless($warning, 404);

                $employee = $this->employeesFor($request->user())->whereKey($warning->employee_id)->firstOrFail();
                $this->rejectOperationIf(
                    $input['reason_type'] === 'theft' && (int) $warning->level !== 3,
                    'Kategori pencurian/penggelapan hanya dapat digunakan pada SP3.',
                );

                $otherIssuedWarnings = DB::table('warning_letters')
                    ->where('employee_id', $warning->employee_id)
                    ->where('status', 'issued')
                    ->where('id', '!=', $warning->id)
                    ->lockForUpdate()
                    ->get(['level', 'issued_at']);
                $previousDate = $otherIssuedWarnings
                    ->where('level', '<', $warning->level)
                    ->max('issued_at');
                $nextDate = $otherIssuedWarnings
                    ->where('level', '>', $warning->level)
                    ->min('issued_at');
                $this->rejectOperationIf(
                    $previousDate && $issuedAt->lt(Carbon::parse($previousDate)),
                    'Tanggal SP tidak boleh lebih awal dari SP sebelumnya.',
                );
                $this->rejectOperationIf(
                    $nextDate && $issuedAt->gt(Carbon::parse($nextDate)),
                    'Tanggal SP tidak boleh lebih akhir dari SP berikutnya.',
                );

                $expiresAt = (int) $warning->level === 3
                    ? $issuedAt->toDateString()
                    : $issuedAt->copy()->addMonthNoOverflow()->subDay()->toDateString();
                $affectedPeriods = collect([
                    [$warning->issued_at, $warning->expires_at],
                    [$issuedAt->toDateString(), $expiresAt],
                ])->flatMap(function (array $range) {
                    $periods = [];
                    $period = Carbon::parse($range[0])->startOfMonth();
                    $lastPeriod = Carbon::parse($range[1])->startOfMonth();
                    while ($period->lte($lastPeriod)) {
                        $periodStart = $period->copy()->startOfMonth();
                        $periodEnd = $period->copy()->day(25);
                        if (Carbon::parse($range[0])->lte($periodEnd) && Carbon::parse($range[1])->gte($periodStart)) {
                            $periods[] = [$period->month, $period->year];
                        }
                        $period->addMonth();
                    }

                    return $periods;
                })->unique(fn (array $period) => $period[0].'-'.$period[1]);
                foreach ($affectedPeriods as [$month, $year]) {
                    $lockedPayroll = DB::table('payrolls')
                        ->where('employee_id', $warning->employee_id)
                        ->where('period_month', $month)
                        ->where('period_year', $year)
                        ->whereIn('status', ['approved', 'paid'])
                        ->lockForUpdate()
                        ->exists();
                    $this->rejectOperationIf($lockedPayroll, 'SP tidak dapat diubah karena periode payroll terkait sudah disetujui atau dibayar.');
                }

                DB::table('warning_letters')->where('id', $warning->id)->update([
                    'reason_type' => $input['reason_type'],
                    'reason' => $input['reason'],
                    'issued_at' => $issuedAt->toDateString(),
                    'expires_at' => $expiresAt,
                    'updated_at' => now(),
                ]);
                if ((int) $warning->level === 3
                    && $employee->employment_status === Employee::STATUS_RESIGNED
                    && $employee->resigned_at?->toDateString() === $warning->issued_at) {
                    DB::table('employees')->where('id', $employee->id)->update([
                        'resigned_at' => $issuedAt->toDateString(),
                        'updated_at' => now(),
                    ]);
                }

                return $warning->employee_id;
            });
            $this->resynchronizeDraftPayrollsForEmployee(
                $employeeId,
                $userId,
                $policy,
                $request->user()->role === User::ROLE_SUPERVISOR
                    ? $this->scheduleOutletIds($request->user())
                    : null,
            );
        } elseif ($module === 'warnings' && in_array($validated['action'], ['issue', 'reject-warning'], true)) {
            abort_unless($request->user()->hasRole(User::ROLE_MANAGER, User::ROLE_ADMIN), 403);
            $warning = DB::table('warning_letters')->where('id', $id)->where('status', 'pending')->first();
            abort_unless($warning, 404);
            $employee = $this->employeesFor($request->user())->whereKey($warning->employee_id)->firstOrFail();
            $issuedAt = Carbon::parse($warning->issued_at);
            if ($validated['action'] === 'issue') {
                $nextLevel = $this->nextWarningLevel($employee->id);
                $directTheftSp3 = (int) $warning->level === 3 && $warning->reason_type === 'theft';
                $this->rejectOperationIf(
                    ! $directTheftSp3 && ($nextLevel === null || (int) $warning->level !== $nextLevel),
                    'Urutan SP tidak sesuai. SP harus diterbitkan bertahap dan maksimal sampai SP3.',
                );
            }
            DB::table('warning_letters')->where('id', $id)->where('status', 'pending')->update([
                'status' => $validated['action'] === 'issue' ? 'issued' : 'rejected',
                'issued_by' => $validated['action'] === 'issue' ? $userId : null,
                'source' => $validated['action'] === 'issue' ? 'manual' : $warning->source,
                'expires_at' => (int) $warning->level === 3
                    ? $issuedAt->toDateString()
                    : $issuedAt->copy()->addMonthNoOverflow()->subDay()->toDateString(),
                'updated_at' => now(),
            ]);
            if ($validated['action'] === 'issue' && (int) $warning->level === 3) {
                DB::table('warning_letters')->where('id', $id)->update([
                    'termination_previous_status' => $employee->employment_status,
                    'termination_previous_resigned_at' => $employee->resigned_at?->toDateString(),
                    'termination_previous_user_role' => $employee->user?->role,
                    'termination_previous_user_active' => $employee->user?->is_active,
                ]);
                $this->terminateEmployeeForSp3($employee, $issuedAt);
            }
            if ($validated['action'] === 'issue') {
                $this->resynchronizeDraftPayrollsForEmployee($warning->employee_id, $userId, $policy);
            }
            if (User::query()->whereKey($warning->created_by)->where('role', User::ROLE_SUPERVISOR)->exists()) {
                $emailSent = $emailNotifications->sendWorkflowNotification(
                    User::query()->whereKey($warning->created_by)->get(),
                    'warning_decided',
                    $validated['action'] === 'issue' ? 'Pengajuan SP diterbitkan' : 'Pengajuan SP ditolak',
                    $validated['action'] === 'issue'
                        ? 'Manager telah menerbitkan surat peringatan yang Anda ajukan.'
                        : 'Manager menolak surat peringatan yang Anda ajukan.',
                    route('hr.operations.index', ['module' => 'warnings']),
                    'Lihat pengajuan SP',
                    [
                        'Nama staf' => $employee->full_name,
                        'Tingkat SP' => 'SP'.(int) $warning->level,
                        'Status' => $validated['action'] === 'issue' ? 'Diterbitkan' : 'Ditolak',
                    ],
                    ['warning_id' => $warning->id],
                );
            }
        } elseif ($module === 'warnings' && in_array($validated['action'], ['approve-warning-change', 'reject-warning-change'], true)) {
            abort_unless($request->user()->hasRole(User::ROLE_MANAGER, User::ROLE_ADMIN), 403);
            $approvedEmployeeId = DB::transaction(function () use ($id, $validated, $userId, $request) {
                $change = DB::table('warning_letter_change_requests')
                    ->where('id', $id)
                    ->where('status', 'pending')
                    ->lockForUpdate()
                    ->first();
                abort_unless($change, 404);
                $warning = DB::table('warning_letters')
                    ->where('id', $change->warning_letter_id)
                    ->where('status', 'issued')
                    ->lockForUpdate()
                    ->first();
                abort_unless($warning, 404);
                $employee = $this->employeesFor($request->user())->whereKey($warning->employee_id)->firstOrFail();

                if ($validated['action'] === 'reject-warning-change') {
                    DB::table('warning_letter_change_requests')->where('id', $change->id)->update([
                        'status' => 'rejected',
                        'decided_by' => $userId,
                        'decided_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return null;
                }

                if ($change->request_type === 'update') {
                    $newIssuedAt = Carbon::parse($change->issued_at)->startOfDay();
                    $this->rejectOperationIf(
                        $change->reason_type === 'theft' && (int) $warning->level !== 3,
                        'Kategori pencurian/penggelapan hanya dapat digunakan pada SP3.',
                    );
                    $otherIssuedWarnings = DB::table('warning_letters')
                        ->where('employee_id', $warning->employee_id)
                        ->where('status', 'issued')
                        ->where('id', '!=', $warning->id)
                        ->lockForUpdate()
                        ->get(['level', 'issued_at']);
                    $previousDate = $otherIssuedWarnings->where('level', '<', $warning->level)->max('issued_at');
                    $nextDate = $otherIssuedWarnings->where('level', '>', $warning->level)->min('issued_at');
                    $this->rejectOperationIf($previousDate && $newIssuedAt->lt(Carbon::parse($previousDate)), 'Tanggal SP tidak boleh lebih awal dari SP sebelumnya.');
                    $this->rejectOperationIf($nextDate && $newIssuedAt->gt(Carbon::parse($nextDate)), 'Tanggal SP tidak boleh lebih akhir dari SP berikutnya.');
                    $expiresAt = (int) $warning->level === 3
                        ? $newIssuedAt->toDateString()
                        : $newIssuedAt->copy()->addMonthNoOverflow()->subDay()->toDateString();
                    $this->assertWarningPeriodsUnlocked($warning->employee_id, [
                        [$warning->issued_at, $warning->expires_at],
                        [$newIssuedAt->toDateString(), $expiresAt],
                    ]);
                    DB::table('warning_letters')->where('id', $warning->id)->update([
                        'reason_type' => $change->reason_type,
                        'reason' => $change->reason,
                        'issued_at' => $newIssuedAt->toDateString(),
                        'expires_at' => $expiresAt,
                        'updated_at' => now(),
                    ]);
                    if ((int) $warning->level === 3
                        && $employee->employment_status === Employee::STATUS_RESIGNED
                        && $employee->resigned_at?->toDateString() === $warning->issued_at) {
                        DB::table('employees')->where('id', $employee->id)->update([
                            'resigned_at' => $newIssuedAt->toDateString(),
                            'updated_at' => now(),
                        ]);
                    }
                } elseif ($change->request_type === 'delete') {
                    $this->assertWarningPeriodsUnlocked($warning->employee_id, [
                        [$warning->issued_at, $warning->expires_at],
                    ]);
                    if ((int) $warning->level === 3) {
                        $this->rejectOperationIf(
                            ! (
                            $warning->termination_previous_status !== null
                                && $employee->employment_status === Employee::STATUS_RESIGNED
                                && $employee->resigned_at?->toDateString() === $warning->issued_at
                            ),
                            'SP3 tidak dapat dihapus otomatis karena data status sebelum SP3 tidak tersedia atau sudah berubah.',
                        );
                        DB::table('employees')->where('id', $employee->id)->update([
                            'employment_status' => $warning->termination_previous_status,
                            'resigned_at' => $warning->termination_previous_resigned_at,
                            'updated_at' => now(),
                        ]);
                        if ($employee->user_id) {
                            DB::table('users')->where('id', $employee->user_id)->update([
                                'role' => $warning->termination_previous_user_role ?? User::ROLE_USER,
                                'is_active' => $warning->termination_previous_user_active ?? true,
                                'updated_at' => now(),
                            ]);
                        }
                    }
                    DB::table('warning_letters')->where('id', $warning->id)->update([
                        'status' => 'revoked',
                        'updated_at' => now(),
                    ]);
                } else {
                    throw ValidationException::withMessages([
                        'operation' => 'Jenis perubahan SP tidak valid.',
                    ]);
                }

                DB::table('warning_letter_change_requests')->where('id', $change->id)->update([
                    'status' => 'approved',
                    'decided_by' => $userId,
                    'decided_at' => now(),
                    'updated_at' => now(),
                ]);

                return $warning->employee_id;
            });
            if ($approvedEmployeeId) {
                $this->resynchronizeDraftPayrollsForEmployee($approvedEmployeeId, $userId, $policy);
            }
        } elseif ($module === 'payroll' && $validated['action'] === 'approve') {
            $query = DB::table('payrolls')->where('id', $id)->where('status', 'draft');
            if ($request->user()->role === User::ROLE_SUPERVISOR) {
                $query->whereIn('employee_id', Employee::query()
                    ->whereIn('outlet_id', $this->scheduleOutletIds($request->user()))
                    ->select('id'));
            }
            $updated = $query->update([
                'status' => 'approved',
                'approved_by' => $userId,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            $this->rejectOperationIf($updated !== 1, 'Hanya payroll berstatus draft yang dapat disetujui.');
        } elseif ($module === 'payroll' && $validated['action'] === 'mark-paid') {
            $query = DB::table('payrolls')->where('id', $id)->where('status', 'approved');
            if ($request->user()->role === User::ROLE_SUPERVISOR) {
                $query->whereIn('employee_id', Employee::query()
                    ->whereIn('outlet_id', $this->scheduleOutletIds($request->user()))
                    ->select('id'));
            }
            $updated = $query->update([
                'status' => 'paid',
                'approved_by' => $userId,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            $this->rejectOperationIf($updated !== 1, 'Payroll harus disetujui sebelum ditandai sebagai dibayar.');
        } elseif ($module === 'payroll' && $validated['action'] === 'complete') {
            abort(404);
        } else {
            abort(404);
        }

        $response = back()->with('success', 'Perubahan berhasil disimpan.');

        return $emailSent === null ? $response : $this->withEmailWarning($response, $emailSent);
    }

    private function createEmployee(Request $request): RedirectResponse
    {
        $leader = $request->user()->role === User::ROLE_LEADER;
        $supervisor = $request->user()->role === User::ROLE_SUPERVISOR;
        $profile = $leader ? $this->leaderProfile($request->user()) : null;
        $assignableStatuses = $supervisor
            ? [Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT, Employee::STATUS_RESIGNED]
            : Employee::STATUSES;
        $selectedUserId = $request->user()->isAdmin() ? $request->input('user_id') : null;
        $createsLeaderAccount = $request->input('position') === 'leader' && ! $selectedUserId;
        $accountEmailRules = ['nullable', 'email', 'max:255'];
        $accountEmailRules[] = $selectedUserId
            ? Rule::unique('users', 'email')->ignore($selectedUserId)
            : 'unique:users,email';
        $validated = $request->validate([
            'full_name' => 'required|string|max:255',
            'employee_number' => 'nullable|string|max:64|unique:employees,employee_number',
            'fingerprint_id' => 'nullable|string|max:64|unique:employees,fingerprint_id',
            ...($request->user()->isAdmin() ? [
                'user_id' => [
                    'nullable',
                    'uuid',
                    Rule::exists('users', 'id')->where('role', User::ROLE_USER),
                    Rule::unique('employees', 'user_id'),
                ],
            ] : []),
            'outlet_id' => $leader
                ? [Rule::prohibitedIf(true)]
                : [
                    'required',
                    'string',
                    'exists:outlets,id',
                    ...($supervisor ? [Rule::in($this->scheduleOutletIds($request->user()))] : []),
                ],
            'division_id' => $leader
                ? [Rule::prohibitedIf(true)]
                : ['required', 'uuid', 'exists:divisions,id'],
            'position' => [
                $leader ? Rule::prohibitedIf(true) : ($supervisor ? 'required' : 'nullable'),
                'string',
                'max:120',
                Rule::in($supervisor ? ['crew', 'leader'] : Employee::POSITION_OPTIONS),
            ],
            'account_email' => [
                Rule::requiredIf($createsLeaderAccount),
                ...$accountEmailRules,
            ],
            'account_password' => [
                Rule::requiredIf($createsLeaderAccount),
                'nullable',
                'string',
                'min:8',
            ],
            'employment_status' => ['required', Rule::in($assignableStatuses)],
            'hired_at' => 'nullable|date',
            'daily_base_salary' => 'required|integer|min:0',
            'bank_name' => 'nullable|string|max:120',
            'bank_account_number' => 'nullable|string|max:64',
            'bank_account_holder' => 'nullable|string|max:255',
        ]);
        if ($leader) {
            $validated['outlet_id'] = $profile->outlet_id;
            $validated['division_id'] = $profile->division_id;
            $validated['position'] = 'crew';
        }
        $validated['position'] ??= null;
        $validated['resigned_at'] = $validated['employment_status'] === Employee::STATUS_RESIGNED
            ? now()->toDateString()
            : null;
        $userId = $request->user()->isAdmin() ? ($validated['user_id'] ?? null) : null;
        DB::transaction(function () use ($validated, $userId) {
            $employee = new Employee;
            $this->saveEmployeeWithLogin($employee, $validated, $userId);
        });

        return back()->with('success', 'Data staf berhasil ditambahkan.');
    }

    /**
     * Save the employee and keep its linked login role synchronized with the job status.
     *
     * @param  array<string, mixed>  $input
     */
    private function saveEmployeeWithLogin(Employee $employee, array $input, ?string $userId): void
    {
        $isLeaderPosition = ($input['position'] ?? null) === 'leader';
        $accountEmail = $isLeaderPosition ? ($input['account_email'] ?? null) : null;
        $accountPassword = $isLeaderPosition ? ($input['account_password'] ?? null) : null;
        unset($input['account_email'], $input['account_password'], $input['user_id']);

        $previousUser = $employee->exists ? $employee->user : null;
        if ($previousUser && $previousUser->id !== $userId) {
            $previousUser->update([
                'role' => User::ROLE_USER,
                'is_active' => $input['employment_status'] !== Employee::STATUS_RESIGNED,
            ]);
        }

        if (($input['position'] ?? null) === 'leader' && ! $userId && $accountEmail && $accountPassword) {
            $user = User::create([
                'name' => $input['full_name'],
                'email' => $accountEmail,
                'password' => $accountPassword,
                'role' => User::ROLE_LEADER,
                'is_active' => $input['employment_status'] !== Employee::STATUS_RESIGNED,
            ]);
            $userId = $user->id;
        }

        $input['user_id'] = $userId;
        $employee->fill($input);
        $employee->save();

        if (! $userId) {
            return;
        }

        $user = User::findOrFail($userId);
        $user->name = $input['full_name'];
        $user->role = ($input['position'] ?? null) === 'leader' && $input['employment_status'] !== Employee::STATUS_RESIGNED
            ? User::ROLE_LEADER
            : User::ROLE_USER;
        $user->is_active = $input['employment_status'] !== Employee::STATUS_RESIGNED;
        if ($accountEmail) {
            $user->email = $accountEmail;
        }
        if ($accountPassword) {
            $user->password = $accountPassword;
        }
        $user->save();
    }

    private function saveStaffSchedule(Request $request): RedirectResponse
    {
        if ($request->exists('overtime_shift_code')) {
            return $this->saveOvertimeShiftAssignment($request);
        }

        $validated = $request->validate([
            'employee_id' => 'required|uuid',
            'work_date' => 'required|date',
            'schedule_option' => [
                'nullable',
                'required_without:shift_code',
                Rule::in(['1', '1|1', '2', '2|2', 'MIDDLE', 'OFF', 'IZIN', 'CUTI']),
            ],
            'shift_code' => ['required_without:schedule_option', Rule::in(['1', '2', 'MIDDLE', 'OFF', 'IZIN', 'CUTI'])],
            'cashier_count' => [
                'nullable',
                'integer',
                Rule::in([1, 2]),
                Rule::prohibitedIf(
                    $request->filled('cashier_count')
                        && ($request->filled('schedule_option')
                            || ! (($request->input('shift_code') === '1' && (int) $request->input('cashier_count') === 1)
                                || ($request->input('shift_code') === '2' && (int) $request->input('cashier_count') === 2))),
                ),
            ],
            'warehouse_duty' => ['nullable', 'boolean'],
            'notes' => 'nullable|string|max:500',
        ]);
        if (isset($validated['schedule_option'])) {
            [$validated['shift_code'], $cashierCount] = array_pad(explode('|', $validated['schedule_option'], 2), 2, null);
            $validated['cashier_count'] = $cashierCount;
        }
        $employee = $this->employeesFor($request->user())->whereKey($validated['employee_id'])->firstOrFail();
        $this->rejectOperationIf(
            ! ($employee->outlet_id && $employee->division_id && $employee->employment_status !== Employee::STATUS_PENDING_ASSIGNMENT),
            'Lengkapi outlet, divisi, dan status kerja staf sebelum membuat jadwal.',
        );
        $resignedAt = $employee->resigned_at?->toDateString() ?? now()->toDateString();
        $this->rejectOperationIf(
            $employee->employment_status === Employee::STATUS_RESIGNED
                && $validated['work_date'] >= $resignedAt,
            'Jadwal pada atau setelah tanggal resign tidak dapat dibuat.',
        );
        $existing = DB::table('staff_schedules')->where('employee_id', $employee->id)->where('work_date', $validated['work_date'])->first();
        $this->rejectOperationIf(
            $existing?->approval_status === 'pending',
            'Jadwal sedang menunggu keputusan SPV dan belum dapat diubah.',
        );
        if ($validated['shift_code'] === 'OFF'
            && $this->offDaysReserved($employee->id, $validated['work_date'], excludeScheduleId: $existing?->id) >= 4) {
            return back()->withErrors(['shift_code' => 'Jatah empat hari OFF bulanan sudah habis.'])->withInput();
        }
        $approvalStatus = $request->user()->role === User::ROLE_LEADER ? 'draft' : 'approved';

        DB::table('staff_schedules')->updateOrInsert(
            ['employee_id' => $employee->id, 'work_date' => $validated['work_date']],
            [
                'id' => $existing->id ?? (string) Str::uuid(),
                'shift_code' => $validated['shift_code'],
                'cashier_count' => $validated['cashier_count'] ?? null,
                'warehouse_duty' => $request->boolean('warehouse_duty'),
                'notes' => $validated['notes'] ?? null,
                'approval_status' => $approvalStatus,
                'submission_id' => null,
                'created_by' => $request->user()->id,
                'updated_at' => now(),
                'created_at' => $existing->created_at ?? now(),
            ],
        );

        $workDate = Carbon::parse($validated['work_date']);
        $firstDayOfMonth = Carbon::create($workDate->year, $workDate->month, 1);
        $week = intdiv($workDate->day + $firstDayOfMonth->dayOfWeekIso - 2, 7) + 1;

        return redirect()->route('hr.operations.index', [
            'module' => 'schedules',
            'month' => $workDate->month,
            'year' => $workDate->year,
            'week' => $week,
        ])->with(
            'success',
            $approvalStatus === 'draft'
                ? 'Perubahan jadwal tersimpan sebagai draft dan belum berlaku. Ajukan jadwal bulan ini ke SPV untuk persetujuan.'
                : 'Jadwal staf berhasil disimpan.',
        );
    }

    private function submitStaffScheduleMonth(
        Request $request,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_LEADER, 403);
        $period = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2100',
        ]);
        $periodStart = Carbon::create($period['year'], $period['month'], 1);
        $periodEnd = $periodStart->copy()->endOfMonth();

        return $this->submitStaffScheduleRange($request, $emailNotifications, 'monthly', $periodStart, $periodEnd);
    }

    private function submitStaffScheduleWeek(
        Request $request,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_LEADER, 403);
        $period = $request->validate([
            'week_start' => 'required|date_format:Y-m-d',
            'week_end' => 'required|date_format:Y-m-d',
        ]);
        $periodStart = Carbon::createFromFormat('Y-m-d', $period['week_start']);
        $periodEnd = Carbon::createFromFormat('Y-m-d', $period['week_end']);
        $this->rejectOperationIf(
            ! $periodStart->isMonday() || ! $periodEnd->isSameDay($periodStart->copy()->addDays(6)),
            'Pengajuan mingguan harus mencakup Senin sampai Minggu.',
        );

        return $this->submitStaffScheduleRange($request, $emailNotifications, 'weekly', $periodStart, $periodEnd);
    }

    private function submitStaffScheduleRange(
        Request $request,
        EmailNotificationService $emailNotifications,
        string $periodType,
        Carbon $periodStart,
        Carbon $periodEnd,
    ): RedirectResponse {
        $periodStartDate = $periodStart->toDateString();
        $periodEndDate = $periodEnd->toDateString();
        $periodMonth = $periodStart->month;
        $periodYear = $periodStart->year;
        $schedules = DB::table('staff_schedules')
            ->join('employees', 'employees.id', '=', 'staff_schedules.employee_id')
            ->whereIn('staff_schedules.employee_id', $this->employeesFor($request->user())->pluck('id'))
            ->where('staff_schedules.created_by', $request->user()->id)
            ->whereBetween('staff_schedules.work_date', [$periodStartDate, $periodEndDate])
            ->whereIn('staff_schedules.approval_status', ['draft', 'rejected'])
            ->orderBy('staff_schedules.work_date')
            ->get([
                'staff_schedules.id',
                'staff_schedules.employee_id',
                'staff_schedules.work_date',
                'staff_schedules.shift_code',
                'staff_schedules.cashier_count',
                'staff_schedules.warehouse_duty',
                'staff_schedules.notes',
                'employees.outlet_id',
                'employees.division_id',
            ]);
        $this->rejectOperationIf(
            $schedules->isEmpty(),
            $periodType === 'weekly'
                ? 'Tidak ada perubahan jadwal yang perlu diajukan pada minggu ini.'
                : 'Tidak ada perubahan jadwal yang perlu diajukan pada bulan ini.',
        );

        DB::transaction(function () use ($schedules, $request) {
            foreach ($schedules->groupBy(fn ($schedule) => implode('|', [
                $schedule->outlet_id,
                $schedule->division_id,
                Carbon::parse($schedule->work_date)->format('Y-m'),
            ])) as $teamSchedules) {
                $firstSchedule = $teamSchedules->first();
                $monthStart = Carbon::parse($firstSchedule->work_date)->startOfMonth();
                $monthEnd = $monthStart->copy()->endOfMonth();
                $submission = DB::table('staff_schedule_submissions')
                    ->where('outlet_id', $firstSchedule->outlet_id)
                    ->where('division_id', $firstSchedule->division_id)
                    ->where('period_year', $monthStart->year)
                    ->where('period_month', $monthStart->month)
                    ->lockForUpdate()
                    ->first();
                $submissionId = $submission?->id ?? (string) Str::uuid();
                $submissionValues = [
                    'outlet_id' => $firstSchedule->outlet_id,
                    'division_id' => $firstSchedule->division_id,
                    'period_type' => 'monthly',
                    'period_start' => $monthStart->toDateString(),
                    'period_end' => $monthEnd->toDateString(),
                    'period_month' => $monthStart->month,
                    'period_year' => $monthStart->year,
                    'status' => 'pending',
                    'submitted_by' => $request->user()->id,
                    'decided_by' => null,
                    'decided_at' => null,
                    'decision_note' => null,
                    'updated_at' => now(),
                ];
                if ($submission) {
                    DB::table('staff_schedule_submissions')->where('id', $submissionId)->update($submissionValues);
                } else {
                    DB::table('staff_schedule_submissions')->insert($submissionValues + [
                        'id' => $submissionId,
                        'created_at' => now(),
                    ]);
                }

                $teamSchedules->each(fn ($schedule) => DB::table('staff_schedule_submission_items')
                    ->where('submission_id', $submissionId)
                    ->where('schedule_id', $schedule->id)
                    ->delete());
                $items = $teamSchedules->map(fn ($schedule) => [
                    'id' => (string) Str::uuid(),
                    'submission_id' => $submissionId,
                    'schedule_id' => $schedule->id,
                    'employee_id' => $schedule->employee_id,
                    'work_date' => $schedule->work_date,
                    'shift_code' => $schedule->shift_code,
                    'cashier_count' => $schedule->cashier_count,
                    'warehouse_duty' => $schedule->warehouse_duty,
                    'notes' => $schedule->notes,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all();
                DB::table('staff_schedule_submission_items')->insert($items);
                DB::table('staff_schedules')->whereIn('id', $teamSchedules->pluck('id'))->update([
                    'approval_status' => 'pending',
                    'submission_id' => $submissionId,
                    'updated_at' => now(),
                ]);
            }
        });

        $emailSent = true;
        foreach ($schedules->groupBy(fn ($schedule) => implode('|', [
            $schedule->outlet_id,
            $schedule->division_id,
            Carbon::parse($schedule->work_date)->format('Y-m'),
        ])) as $teamSchedules) {
            $firstSchedule = $teamSchedules->first();
            $outlet = Outlet::find($firstSchedule->outlet_id);
            $division = Division::find($firstSchedule->division_id);
            $submission = DB::table('staff_schedule_submissions')
                ->where('outlet_id', $firstSchedule->outlet_id)
                ->where('division_id', $firstSchedule->division_id)
                ->where('period_year', Carbon::parse($firstSchedule->work_date)->year)
                ->where('period_month', Carbon::parse($firstSchedule->work_date)->month)
                ->where('submitted_by', $request->user()->id)
                ->where('status', 'pending')
                ->first();

            if ($submission) {
                $emailSent = $emailNotifications->sendWorkflowNotification(
                    $this->supervisorsForOutlet($firstSchedule->outlet_id),
                    'schedule_submitted',
                    'Pengajuan jadwal menunggu persetujuan',
                    $request->user()->name.' mengajukan jadwal untuk diperiksa.',
                    route('hr.operations.index', ['module' => 'approvals']),
                    'Buka pengajuan jadwal',
                    [
                        'Outlet' => $outlet?->name ?? $firstSchedule->outlet_id,
                        'Divisi' => $division?->name ?? $firstSchedule->division_id,
                        'Periode' => Carbon::parse($submission->period_start)->translatedFormat('d M Y')
                            .' – '.Carbon::parse($submission->period_end)->translatedFormat('d M Y'),
                    ],
                    ['submission_id' => $submission->id],
                ) && $emailSent;
            }
        }

        $monthWeekStart = Carbon::create($periodStart->year, $periodStart->month, 1)
            ->startOfWeek(Carbon::MONDAY);
        $week = intdiv((int) $monthWeekStart->diffInDays($periodStart), 7) + 1;

        $response = redirect()->route('hr.operations.index', [
            'module' => 'schedules',
            'month' => Carbon::parse($periodStartDate)->month,
            'year' => Carbon::parse($periodStartDate)->year,
            'week' => $week,
        ])->with(
            'success',
            $periodType === 'weekly'
                ? 'Jadwal minggu '.$periodStart->format('d/m/Y').'–'.$periodEnd->format('d/m/Y').' berhasil ditambahkan ke pengajuan bulanan ke SPV.'
                : 'Jadwal bulan '.$periodStart->translatedFormat('F Y').' berhasil diperbarui pada pengajuan bulanan ke SPV.',
        );

        return $this->withEmailWarning($response, $emailSent);
    }

    private function saveOvertimeShiftAssignment(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|uuid',
            'work_date' => 'required|date',
            'overtime_shift_code' => ['nullable', Rule::in(['1', '2', 'MIDDLE'])],
            'overtime_replacement_employee_id' => [
                'nullable',
                'uuid',
                Rule::requiredIf($request->filled('overtime_shift_code')),
                'exists:employees,id',
            ],
        ]);
        $employee = $this->employeesFor($request->user())->whereKey($validated['employee_id'])->firstOrFail();
        $schedule = DB::table('staff_schedules')
            ->where('employee_id', $employee->id)
            ->where('work_date', $validated['work_date'])
            ->first();
        $this->rejectOperationIf(
            $schedule?->approval_status === 'pending',
            'Jadwal sedang menunggu keputusan SPV dan belum dapat diubah.',
        );
        if (empty($validated['overtime_shift_code']) && ! empty($validated['overtime_replacement_employee_id'])) {
            return back()->withErrors([
                'overtime_replacement_employee_id' => 'Pilih shift lembur terlebih dahulu sebelum memilih staf yang digantikan.',
            ])->withInput();
        }
        $replacement = isset($validated['overtime_replacement_employee_id'])
            ? $this->employeesFor($request->user())->whereKey($validated['overtime_replacement_employee_id'])->firstOrFail()
            : null;
        if ($replacement) {
            $this->rejectOperationIf(
                ! ($replacement->id !== $employee->id
                    && $replacement->outlet_id === $employee->outlet_id
                    && $replacement->division_id === $employee->division_id),
                'Staf yang digantikan harus anggota divisi dan outlet yang sama.',
            );
        }

        if (! $schedule && empty($validated['overtime_shift_code'])) {
            return back()->with('success', 'Tidak ada penugasan lembur yang perlu dihapus.');
        }

        DB::transaction(function () use ($schedule, $employee, $validated, $replacement, $request) {
            if (! $schedule) {
                DB::table('staff_schedules')->insert([
                    'id' => (string) Str::uuid(),
                    'employee_id' => $employee->id,
                    'work_date' => $validated['work_date'],
                    'shift_code' => 'OFF',
                    'warehouse_duty' => false,
                    'overtime_shift_code' => $validated['overtime_shift_code'],
                    'overtime_replacement_employee_id' => $replacement?->id,
                    'overtime_schedule_generated' => true,
                    'notes' => 'Jadwal OFF dibuat otomatis untuk penugasan lembur pershift.',
                    'approval_status' => $request->user()->role === User::ROLE_LEADER ? 'draft' : 'approved',
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return;
            }

            if (empty($validated['overtime_shift_code']) && $schedule->overtime_schedule_generated) {
                DB::table('staff_schedules')->where('id', $schedule->id)->delete();

                return;
            }

            DB::table('staff_schedules')->where('id', $schedule->id)->update([
                'overtime_shift_code' => $validated['overtime_shift_code'] ?? null,
                'overtime_replacement_employee_id' => $replacement?->id,
                'approval_status' => $request->user()->role === User::ROLE_LEADER ? 'draft' : 'approved',
                'submission_id' => null,
                'created_by' => $request->user()->id,
                'updated_at' => now(),
            ]);
        });

        return back()->with(
            'success',
            $replacement
                ? 'Lembur pershift dan staf yang digantikan berhasil disimpan.'
                : 'Penugasan lembur pershift berhasil dihapus.',
        );
    }

    private function createLeaveRequest(
        Request $request,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $employee = $request->user()->employee;
        abort_unless($employee, 403, 'Akun ini belum ditautkan ke data staf.');
        if ($request->input('request_type') === 'attendance_exception') {
            return $this->createAttendanceExceptionRequest($request, $employee, $emailNotifications);
        }
        $validated = $request->validate([
            'requested_date' => 'required|date|after:today',
            'request_type' => ['nullable', Rule::in(['off', 'contract_leave'])],
            'reason' => 'required|string|max:2000',
            'replacement_employee_id' => [
                'nullable',
                'uuid',
                Rule::exists('employees', 'id')
                    ->where('outlet_id', $employee->outlet_id)
                    ->where('division_id', $employee->division_id)
                    ->where(fn ($query) => $query->where('employment_status', '!=', Employee::STATUS_RESIGNED)),
            ],
        ]);
        $date = Carbon::parse($validated['requested_date']);
        if ($date->isWeekend()) {
            return back()->withErrors(['requested_date' => 'Pengajuan libur hanya dapat diajukan pada hari kerja.'])->withInput();
        }
        $requestType = $validated['request_type'] ?? 'off';
        if ($requestType === 'off' && $this->offDaysReserved($employee->id, $date->toDateString()) >= 4) {
            return back()->withErrors(['requested_date' => 'Jatah empat hari OFF bulanan sudah habis.'])->withInput();
        }
        if ($requestType === 'contract_leave') {
            if ($date->lt(now()->addMonth()) || empty($validated['replacement_employee_id'])) {
                return back()->withErrors(['requested_date' => 'Cuti kontrak harus diajukan minimal satu bulan sebelumnya dan mencantumkan staf pengganti.'])->withInput();
            }
            $contractStart = Carbon::parse($employee->contract_starts_at ?? $employee->hired_at ?? now());
            $contractEnd = Carbon::parse($employee->contract_ends_at ?? $contractStart->copy()->addMonths(6));
            $reservedLeaveDays = DB::table('leave_requests')->where('employee_id', $employee->id)
                ->where('request_type', 'contract_leave')->whereIn('status', ['pending', 'approved'])
                ->whereBetween('requested_date', [$contractStart->toDateString(), $contractEnd->toDateString()])
                ->count();
            if ($reservedLeaveDays >= 6) {
                return back()->withErrors(['requested_date' => 'Jatah cuti enam hari per periode kontrak telah habis. Hubungi Manager untuk evaluasi.'])->withInput();
            }
        }
        if (DB::table('staff_schedules')->where('employee_id', $employee->id)->where('work_date', $date->toDateString())->exists()) {
            return back()->withErrors(['requested_date' => 'Tanggal tersebut sudah memiliki jadwal yang dirilis.'])->withInput();
        }
        if (today()->diffInDays($date, false) < 2) {
            return back()->withErrors(['requested_date' => 'Pengajuan harus masuk minimal H-2.'])->withInput();
        }

        DB::table('leave_requests')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'request_type' => $requestType,
            'requested_date' => $date->toDateString(),
            'reason' => $validated['reason'],
            'replacement_employee_id' => $validated['replacement_employee_id'] ?? null,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $emailSent = $emailNotifications->sendWorkflowNotification(
            $this->supervisorsForOutlet($employee->outlet_id),
            'leave_submitted',
            'Pengajuan izin menunggu persetujuan',
            $request->user()->name.' mengirim pengajuan izin/libur untuk diperiksa.',
            route('hr.operations.index', ['module' => 'approvals']),
            'Buka menu approval',
            [
                'Tanggal' => $date->format('d/m/Y'),
                'Jenis' => $requestType === 'contract_leave' ? 'Cuti kontrak' : 'Hari libur',
                'Nama staf' => $employee->full_name,
                'Outlet' => $employee->outlet?->name ?? $employee->outlet_id,
                'Alasan' => $validated['reason'],
            ],
            ['employee_id' => $employee->id],
        );

        return $this->withEmailWarning(
            back()->with('success', 'Pengajuan libur terkirim untuk persetujuan SPV.'),
            $emailSent,
        );
    }

    private function offDaysReserved(
        string $employeeId,
        string $date,
        ?string $excludeLeaveRequestId = null,
        ?string $excludeScheduleId = null,
    ): int {
        $month = Carbon::parse($date);
        $monthStart = $month->copy()->startOfMonth()->toDateString();
        $monthEnd = $month->copy()->endOfMonth()->toDateString();
        $scheduledOffDates = DB::table('staff_schedules')->where('employee_id', $employeeId)
            ->whereBetween('work_date', [$monthStart, $monthEnd])
            ->where('shift_code', 'OFF')
            ->when($excludeScheduleId, fn ($query) => $query->where('id', '!=', $excludeScheduleId))
            ->pluck('work_date');
        $requestedOffDates = DB::table('leave_requests')->where('employee_id', $employeeId)
            ->where('request_type', 'off')
            ->whereIn('status', ['pending', 'approved'])
        ->whereBetween('requested_date', [$monthStart, $monthEnd])
            ->when($excludeLeaveRequestId, fn ($query) => $query->where('id', '!=', $excludeLeaveRequestId))
            ->pluck('requested_date');

        return $scheduledOffDates->merge($requestedOffDates)->unique()->count();
    }

    private function assertContractLeaveCanBeApproved(object $leaveRequest, Employee $employee): void
    {
        $this->rejectOperationIf(! $leaveRequest->replacement_employee_id, 'Cuti kontrak wajib memiliki staf pengganti.');
        $replacement = Employee::query()
            ->whereKey($leaveRequest->replacement_employee_id)
            ->where('outlet_id', $employee->outlet_id)
            ->where('division_id', $employee->division_id)
            ->where('employment_status', '!=', Employee::STATUS_RESIGNED)
            ->first();
        $this->rejectOperationIf(! $replacement, 'Staf pengganti harus aktif pada outlet dan divisi yang sama.');

        $contractStart = Carbon::parse($employee->contract_starts_at ?? $employee->hired_at ?? now());
        $contractEnd = Carbon::parse($employee->contract_ends_at ?? $contractStart->copy()->addMonths(6));
        $reservedLeaveDays = DB::table('leave_requests')->where('employee_id', $employee->id)
            ->where('request_type', 'contract_leave')
            ->whereIn('status', ['pending', 'approved'])
            ->whereBetween('requested_date', [$contractStart->toDateString(), $contractEnd->toDateString()])
            ->where('id', '!=', $leaveRequest->id)
            ->count();
        $this->rejectOperationIf($reservedLeaveDays >= 6, 'Jatah enam hari cuti per periode kontrak sudah habis.');
    }

    private function createAttendanceExceptionRequest(
        Request $request,
        Employee $employee,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $isLeader = $request->user()->role === User::ROLE_LEADER;
        $validated = $request->validate([
            'employee_id' => $isLeader
                ? [
                    'required',
                    'uuid',
                    Rule::exists('employees', 'id')
                        ->where('outlet_id', $employee->outlet_id)
                        ->where('division_id', $employee->division_id)
                        ->whereIn('employment_status', [Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT]),
                ]
                : 'prohibited',
            'work_date' => 'required|date|after_or_equal:today',
            'exception_type' => ['required', Rule::in(['college', 'disaster', 'other'])],
            'exception_type_detail' => [
                'required_if:exception_type,other',
                'nullable',
                'string',
                'max:100',
                'prohibited_unless:exception_type,other',
            ],
            'reason' => 'required|string|max:2000',
            'evidence' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,bmp,webp,heic,heif', 'max:5120'],
        ]);
        if ($isLeader) {
            $employee = $this->employeesFor($request->user())
                ->whereKey($validated['employee_id'])
                ->whereIn('employment_status', [Employee::STATUS_TRAINING, Employee::STATUS_CONTRACT])
                ->firstOrFail();
        }
        $schedule = DB::table('staff_schedules')
            ->where('employee_id', $employee->id)
            ->where('work_date', $validated['work_date'])
            ->where('approval_status', 'approved')
            ->first();
        $start = $this->shiftStart($schedule?->shift_code, $employee->outlet_id);
        if (! $start) {
            return back()->withErrors([
                'work_date' => 'Jadwal shift kerja untuk tanggal tersebut belum tersedia. Minta Leader mengatur jadwal terlebih dahulu.',
            ])->withInput();
        }
        if (! Carbon::parse($validated['work_date'].' '.$start)->isFuture()) {
            return back()->withErrors([
                'work_date' => 'Permohonan pengecualian harus dikirim sebelum shift dimulai. Pilih tanggal shift yang belum dimulai.',
            ])->withInput();
        }
        $evidencePath = $request->file('evidence')?->store('attendance-exceptions', 'public');
        DB::table('attendance_exceptions')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => $validated['work_date'],
            'exception_type' => $validated['exception_type'],
            'exception_type_detail' => $validated['exception_type_detail'] ?? null,
            'evidence_path' => $evidencePath,
            'reason' => $validated['reason'],
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $emailSent = $emailNotifications->sendWorkflowNotification(
            $this->supervisorsForOutlet($employee->outlet_id),
            'attendance_exception_submitted',
            'Permohonan pengecualian presensi menunggu persetujuan',
            $request->user()->name.' mengirim permohonan pengecualian presensi.',
            route('hr.operations.index', ['module' => 'approvals']),
            'Buka menu approval',
            [
                'Nama staf' => $employee->full_name,
                'Tanggal shift' => Carbon::parse($validated['work_date'])->format('d/m/Y'),
                'Jenis' => $validated['exception_type'],
                'Alasan' => $validated['reason'],
            ],
            ['employee_id' => $employee->id],
        );

        return $this->withEmailWarning(
            back()->with('success', 'Permohonan pengecualian terkirim. Persetujuan wajib diberikan sebelum shift dimulai.'),
            $emailSent,
        );
    }

    private function createMaintenance(
        Request $request,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $profile = $request->user()->role === User::ROLE_LEADER ? $this->leaderProfile($request->user()) : null;
        $validated = $request->validate([
            'outlet_id' => [$profile ? 'nullable' : 'required', 'string', 'exists:outlets,id'],
            'division_id' => [$profile ? 'nullable' : 'required', 'uuid', 'exists:divisions,id'],
            'item_name' => 'required|string|max:255',
            'pic' => 'nullable|string|max:255',
            'reported_at' => 'required|date',
            'details' => 'required|string|max:5000',
            'photo' => 'nullable|image|max:5120',
            'progress' => ['required', Rule::in(['pending', 'process', 'completed'])],
        ]);
        $photoPath = $request->file('photo')?->store('maintenance', 'public');
        if ($request->hasFile('photo') && ! $photoPath) {
            abort(500, 'Foto maintenance gagal disimpan. Coba unggah ulang.');
        }
        $maintenanceId = (string) Str::uuid();
        $outletId = $profile?->outlet_id ?? $validated['outlet_id'];
        $divisionId = $profile?->division_id ?? $validated['division_id'];
        DB::table('maintenance_forms')->insert([
            'id' => $maintenanceId,
            'outlet_id' => $outletId,
            'division_id' => $divisionId,
            'period_month' => Carbon::parse($validated['reported_at'])->month,
            'period_year' => Carbon::parse($validated['reported_at'])->year,
            ...array_diff_key($validated, array_flip(['outlet_id', 'division_id', 'photo'])),
            'pic' => $profile?->full_name ?? $request->user()->name,
            'photo_path' => $photoPath,
            'approval_status' => 'pending',
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $outlet = Outlet::find($outletId);
        $division = Division::find($divisionId);
        $emailSent = $emailNotifications->sendWorkflowNotification(
            $this->supervisorsForOutlet($outletId),
            'maintenance_submitted',
            'Laporan maintenance baru menunggu persetujuan',
            $request->user()->name.' mengirim laporan maintenance untuk diperiksa.',
            route('hr.operations.index', ['module' => 'approvals']),
            'Buka menu approval',
            [
                'Outlet' => $outlet?->name ?? $outletId,
                'Divisi' => $division?->name ?? $divisionId,
                'Item' => $validated['item_name'],
                'Tanggal laporan' => Carbon::parse($validated['reported_at'])->format('d/m/Y'),
                'Detail' => $validated['details'],
            ],
            ['maintenance_id' => $maintenanceId],
        );

        return $this->withEmailWarning(back()->with('success', 'Laporan maintenance berhasil dikirim.'), $emailSent);
    }

    private function createBriefing(
        Request $request,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $profile = $request->user()->role === User::ROLE_LEADER ? $this->leaderProfile($request->user()) : null;
        $validated = $request->validate([
            'outlet_id' => [$profile ? 'nullable' : 'required', 'string', 'exists:outlets,id'],
            'division_id' => [$profile ? 'nullable' : 'required', 'uuid', 'exists:divisions,id'],
            'period_date' => 'required|date_format:Y-m-d',
            'point_items' => 'required|array|min:2|max:20',
            'point_items.*' => 'required|string|max:2000',
            'photo' => 'nullable|image|max:5120',
            'notes' => 'nullable|string|max:2000',
        ]);
        $periodDate = Carbon::parse($validated['period_date']);
        if ($periodDate->dayOfWeekIso === 7) {
            return back()->withErrors([
                'period_date' => 'Periode briefing mingguan adalah Senin sampai Sabtu; batas pengumpulan Minggu pukul 00.00.',
            ])->withInput();
        }
        $weekStart = $periodDate->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $periodDate->copy()->endOfWeek(Carbon::SATURDAY);
        $deadline = $weekEnd->copy()->addDay()->startOfDay();
        if (now()->greaterThanOrEqualTo($deadline)) {
            return back()->withErrors([
                'period_date' => 'Deadline briefing pekan ini sudah lewat (Minggu pukul 00.00).',
            ])->withInput();
        }
        $outletId = $profile?->outlet_id ?? $validated['outlet_id'];
        $divisionId = $profile?->division_id ?? $validated['division_id'];
        if (DB::table('briefing_points')
            ->where('outlet_id', $outletId)
            ->where('division_id', $divisionId)
            ->whereBetween('period_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
            ->exists()) {
            return back()->withErrors([
                'period_date' => 'Briefing untuk outlet dan divisi ini sudah dikirim pada pekan tersebut.',
            ])->withInput();
        }
        $briefingId = (string) Str::uuid();
        DB::transaction(function () use ($validated, $request, $outletId, $divisionId, $weekStart, $weekEnd, $briefingId) {
            DB::table('outlets')->where('id', $outletId)->lockForUpdate()->firstOrFail();
            if (DB::table('briefing_points')
                ->where('outlet_id', $outletId)
                ->where('division_id', $divisionId)
                ->whereBetween('period_date', [$weekStart->toDateString(), $weekEnd->toDateString()])
                ->exists()) {
                throw ValidationException::withMessages([
                    'period_date' => 'Briefing untuk outlet dan divisi ini sudah dikirim pada pekan tersebut.',
                ]);
            }
            $photoPath = $request->file('photo')?->store('briefings', 'public');
            $now = now();
            DB::table('briefing_points')->insert([
                'id' => $briefingId,
                'outlet_id' => $outletId,
                'division_id' => $divisionId,
                'period_date' => $validated['period_date'],
                'point_brief' => implode("\n", array_map(
                    fn (string $point, int $index) => ($index + 1).'. '.$point,
                    $validated['point_items'],
                    array_keys($validated['point_items']),
                )),
                'leader_progress' => '0/'.count($validated['point_items']).' poin selesai',
                'approval_status' => 'pending',
                'photo_path' => $photoPath,
                'notes' => $validated['notes'] ?? null,
                'created_by' => $request->user()->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach (array_values($validated['point_items']) as $index => $point) {
                DB::table('briefing_checklist_items')->insert([
                    'id' => (string) Str::uuid(),
                    'briefing_id' => $briefingId,
                    'sort_order' => $index + 1,
                    'item_text' => $point,
                    'is_completed' => false,
                    'progress_note' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        $outlet = Outlet::find($outletId);
        $division = Division::find($divisionId);
        $emailSent = $emailNotifications->sendWorkflowNotification(
            $this->supervisorsForOutlet($outletId),
            'briefing_submitted',
            'Pengajuan briefing baru menunggu persetujuan',
            $request->user()->name.' mengirim point briefing mingguan untuk diperiksa.',
            route('hr.operations.index', ['module' => 'approvals']),
            'Buka menu approval',
            [
                'Outlet' => $outlet?->name ?? $outletId,
                'Divisi' => $division?->name ?? $divisionId,
                'Tanggal periode' => $periodDate->format('d/m/Y'),
                'Jumlah poin' => (string) count($validated['point_items']),
            ],
            ['briefing_id' => $briefingId],
        );

        return $this->withEmailWarning(back()->with('success', 'Point briefing berhasil disimpan.'), $emailSent);
    }

    private function saveSpvSchedule(Request $request): RedirectResponse
    {
        $userId = $request->user()->isAdmin()
            ? $request->validate([
                'user_id' => ['required', 'uuid', Rule::exists('users', 'id')->whereIn('role', [User::ROLE_SUPERVISOR, User::ROLE_MANAGER])],
            ])['user_id']
            : $request->user()->id;
        $scheduleOwner = User::findOrFail($userId);
        $validated = $this->validateSpvScheduleFields($request, null, $scheduleOwner);

        $this->updateSpvSchedule($request, (string) Str::uuid(), $validated, $userId, true);

        return back()->with('success', 'Jadwal dan aktivitas manager/SPV berhasil disimpan.');
    }

    private function validateSpvScheduleFields(Request $request, ?string $scheduleId, User $scheduleOwner): array
    {
        $allowedOutletIds = $this->scheduleOutletIds($scheduleOwner);
        if ($scheduleId !== null) {
            $allowedOutletIds = array_values(array_unique([
                ...$allowedOutletIds,
                ...DB::table('spv_schedule_shifts')->where('schedule_id', $scheduleId)->pluck('outlet_id')->all(),
            ]));
        }
        $workDateRules = ['required', 'date'];
        $uniqueDate = Rule::unique('spv_schedules', 'work_date')->where('user_id', $scheduleOwner->id);
        if ($scheduleId !== null) {
            $uniqueDate->ignore($scheduleId);
        }
        $workDateRules[] = $uniqueDate;

        $rules = [
            'work_date' => $workDateRules,
            'daily_activity' => 'nullable|string|max:10000',
            'shifts' => 'required|array|min:1',
            'shifts.*.outlet_id' => ['required', 'string', 'distinct', Rule::in($allowedOutletIds)],
            'shifts.*.is_off' => 'required|boolean',
            'shifts.*.start_time' => 'nullable|date_format:H:i',
            'shifts.*.end_time' => 'nullable|date_format:H:i',
        ];

        $validator = validator($request->all(), $rules);
        $validator->after(function ($validator) use ($request) {
            foreach ($request->input('shifts', []) as $index => $shift) {
                if (! is_array($shift) || filter_var($shift['is_off'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    continue;
                }

                $start = $shift['start_time'] ?? null;
                $end = $shift['end_time'] ?? null;
                if (! $start) {
                    $validator->errors()->add("shifts.{$index}.start_time", 'Jam mulai wajib diisi jika status bukan OFF.');
                }
                if (! $end) {
                    $validator->errors()->add("shifts.{$index}.end_time", 'Jam selesai wajib diisi jika status bukan OFF.');
                }
                if ($start && $end && $end <= $start) {
                    $validator->errors()->add("shifts.{$index}.end_time", 'Jam selesai harus setelah jam mulai.');
                }
            }
        });

        return $validator->validate();
    }

    private function updateSpvSchedule(Request $request, string $id, array $input, ?string $userId = null, bool $creating = false): void
    {
        $userId ??= $request->user()->id;
        $scheduleOwner = User::findOrFail($userId);
        $assignedOutletIds = $this->scheduleOutletIds($scheduleOwner);
        $existing = $creating ? null : DB::table('spv_schedules')->where('id', $id)->first();
        $outletCodes = Outlet::query()->whereIn('id', collect($input['shifts'])->pluck('outlet_id'))
            ->pluck('code', 'id');
        $outletHours = array_fill_keys(array_values($this->scheduleOutletFields()), null);
        if ($existing) {
            foreach ($outletHours as $field => $value) {
                $outletHours[$field] = $existing->{$field};
            }
        }
        $currentlyAssignedOutletCodes = Outlet::query()
            ->whereIn('id', $assignedOutletIds)
            ->pluck('code')->all();
        foreach ($currentlyAssignedOutletCodes as $code) {
            $field = $this->scheduleOutletFields()[$code] ?? null;
            if ($field) {
                $outletHours[$field] = null;
            }
        }
        foreach ($input['shifts'] as $shift) {
            $code = $outletCodes->get($shift['outlet_id']);
            $field = $this->scheduleOutletFields()[$code] ?? null;
            if ($field) {
                $outletHours[$field] = filter_var($shift['is_off'], FILTER_VALIDATE_BOOLEAN)
                    ? 'OFF'
                    : str_replace(':', '.', $shift['start_time']).' - '.str_replace(':', '.', $shift['end_time']);
            }
        }
        $scheduledOutletIds = collect($input['shifts'])->pluck('outlet_id')->all();
        $allOff = $assignedOutletIds !== []
            && array_diff($assignedOutletIds, $scheduledOutletIds) === []
            && collect($input['shifts'])->every(fn ($shift) => filter_var($shift['is_off'], FILTER_VALIDATE_BOOLEAN))
            && ($creating || ! DB::table('spv_schedule_shifts')
                ->where('schedule_id', $id)
                ->whereNotIn('outlet_id', $assignedOutletIds)
                ->where('is_off', false)
                ->exists());
        $values = [
            'user_id' => $userId,
            'work_date' => $input['work_date'],
            ...$outletHours,
            'daily_activity' => $input['daily_activity'] ?? null,
            'is_off' => $allOff,
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
        ];

        $replaceableOutletIds = $assignedOutletIds;
        DB::transaction(function () use ($creating, $id, $values, $input, $replaceableOutletIds) {
            if ($creating) {
                DB::table('spv_schedules')->insert([
                    'id' => $id,
                    ...$values,
                    'created_at' => now(),
                ]);
            } else {
                DB::table('spv_schedules')->where('id', $id)->update($values);
                DB::table('spv_schedule_shifts')
                    ->where('schedule_id', $id)
                    ->whereIn('outlet_id', $replaceableOutletIds)
                    ->delete();
            }

            foreach ($input['shifts'] as $shift) {
                $isOff = filter_var($shift['is_off'], FILTER_VALIDATE_BOOLEAN);
                DB::table('spv_schedule_shifts')->insert([
                    'id' => (string) Str::uuid(),
                    'schedule_id' => $id,
                    'outlet_id' => $shift['outlet_id'],
                    'start_time' => $isOff ? null : $shift['start_time'],
                    'end_time' => $isOff ? null : $shift['end_time'],
                    'is_off' => $isOff,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function saveSpvOutletAssignments(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')->where('role', User::ROLE_SUPERVISOR)],
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'required|string|distinct|exists:outlets,id',
        ]);
        $outletIds = collect($validated['outlet_ids'])->unique()->values();

        DB::transaction(function () use ($validated, $outletIds) {
            DB::table('spv_outlet_assignments')->where('user_id', $validated['user_id'])->delete();
            foreach ($outletIds as $outletId) {
                DB::table('spv_outlet_assignments')->insert([
                    'user_id' => $validated['user_id'],
                    'outlet_id' => $outletId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return back()->with('success', 'Penugasan outlet SPV berhasil diperbarui.');
    }

    private function createSupervisorAccount(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'required|string|distinct|exists:outlets,id',
        ]);
        $outletIds = collect($validated['outlet_ids'])->unique()->values();

        DB::transaction(function () use ($validated, $outletIds) {
            $supervisor = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => User::ROLE_SUPERVISOR,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
            $this->replaceSupervisorOutlets($supervisor, $outletIds);
        });

        return back()->with('success', 'Akun SPV berhasil dibuat beserta penugasan outlet.');
    }

    private function updateSupervisorAccount(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'uuid', Rule::exists('users', 'id')->where('role', User::ROLE_SUPERVISOR)],
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($request->input('user_id')),
            ],
            'password' => 'nullable|string|min:8|confirmed',
            'outlet_ids' => 'required|array|min:1',
            'outlet_ids.*' => 'required|string|distinct|exists:outlets,id',
        ]);
        $supervisor = User::query()->whereKey($validated['user_id'])
            ->where('role', User::ROLE_SUPERVISOR)
            ->firstOrFail();
        $outletIds = collect($validated['outlet_ids'])->unique()->values();

        DB::transaction(function () use ($supervisor, $validated, $outletIds) {
            $supervisor->name = $validated['name'];
            $supervisor->email = $validated['email'];
            if (($validated['password'] ?? '') !== '') {
                $supervisor->password = $validated['password'];
            }
            $supervisor->save();
            $this->replaceSupervisorOutlets($supervisor, $outletIds);
        });

        return back()->with('success', 'Data akun dan outlet SPV berhasil diperbarui.');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, string>  $outletIds
     */
    private function replaceSupervisorOutlets(User $supervisor, Collection $outletIds): void
    {
        DB::table('spv_outlet_assignments')->where('user_id', $supervisor->id)->delete();
        foreach ($outletIds as $outletId) {
            DB::table('spv_outlet_assignments')->insert([
                'user_id' => $supervisor->id,
                'outlet_id' => $outletId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @return array<string, string>
     */
    private function scheduleOutletFields(): array
    {
        return [
            'SULFAT' => 'sulfat_hours',
            'HERITAGE' => 'heritage_hours',
            'MAD_BAKER' => 'mad_baker_hours',
            'ELPICO' => 'elpico_hours',
        ];
    }

    /**
     * @return list<string>
     */
    private function scheduleOutletIds(User $user): array
    {
        if ($user->isAdmin() || $user->role === User::ROLE_MANAGER) {
            return Outlet::query()->orderBy('name')->pluck('id')->all();
        }

        return DB::table('spv_outlet_assignments')
            ->where('spv_outlet_assignments.user_id', $user->id)
            ->join('outlets', 'spv_outlet_assignments.outlet_id', '=', 'outlets.id')
            ->orderBy('outlets.name')
            ->pluck('outlets.id')
            ->all();
    }

    private function supervisorsForOutlet(string $outletId): Collection
    {
        return User::query()
            ->where('role', User::ROLE_SUPERVISOR)
            ->where('is_active', true)
            ->whereIn('id', DB::table('spv_outlet_assignments')
                ->where('outlet_id', $outletId)
                ->select('user_id'))
            ->get();
    }

    private function managerAndAdminRecipients(): Collection
    {
        return User::query()
            ->whereIn('role', [User::ROLE_MANAGER, User::ROLE_ADMIN])
            ->where('is_active', true)
            ->get();
    }

    private function sendEmployeeWorkflowNotification(
        EmailNotificationService $emailNotifications,
        Employee $employee,
        string $event,
        string $heading,
        string $summary,
        string $actionUrl,
        array $details,
        array $context,
    ): bool {
        $recipients = $employee->user_id
            ? User::query()->whereKey($employee->user_id)->get()
            : collect();

        return $emailNotifications->sendWorkflowNotification(
            $recipients,
            $event,
            $heading,
            $summary,
            $actionUrl,
            'Lihat pengajuan',
            $details,
            $context + ['employee_id' => $employee->id],
        );
    }

    private function withEmailWarning(RedirectResponse $response, bool $emailSent): RedirectResponse
    {
        if (! $emailSent) {
            $response->with(
                'email_warning',
                'Data tersimpan, tetapi sebagian notifikasi email tidak terkirim. Periksa email akun dan penugasan outlet SPV.',
            );
        }

        return $response;
    }

    private function importAttendance(Request $request, FingerprintFileParser $parser, AttendancePolicyService $policy): RedirectResponse
    {
        abort_unless($request->user()->hasRole(User::ROLE_SUPERVISOR, User::ROLE_ADMIN), 403);

        $validated = $request->validate([
            'file' => 'required|file|max:20480|extensions:csv,txt,xls,xlsx',
            'import_outlet_id' => [
                'required',
                'string',
                'exists:outlets,id',
                Rule::in($this->scheduleOutletIds($request->user())),
            ],
            'period_month' => 'required|integer|between:1,12',
            'period_year' => 'required|integer|between:2020,2100',
        ]);
        if (DB::table('payrolls')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->where('employees.outlet_id', $validated['import_outlet_id'])
            ->where('payrolls.period_month', $validated['period_month'])
            ->where('payrolls.period_year', $validated['period_year'])
            ->whereIn('payrolls.status', ['approved', 'paid'])
            ->exists()) {
            return back()->withErrors([
                'file' => 'Presensi outlet ini tidak dapat diimpor ulang karena payroll sudah disetujui atau dibayar.',
            ])->withInput();
        }
        $punches = $parser->parse(
            $request->file('file'),
            (int) $validated['period_month'],
            (int) $validated['period_year'],
        );
        $shiftSchedules = $parser->parseShiftSchedules($request->file('file'));
        $employeeById = Employee::query()
            ->where(fn ($query) => $query
                ->where('outlet_id', $validated['import_outlet_id'])
                ->orWhereNull('outlet_id'))
            ->get(['id', 'fingerprint_id', 'employee_number', 'full_name', 'outlet_id'])
            ->keyBy('id');
        $employeesInOtherOutlets = Employee::query()
            ->whereNotNull('outlet_id')
            ->where('outlet_id', '!=', $validated['import_outlet_id'])
            ->get(['id', 'employee_number', 'fingerprint_id', 'full_name', 'outlet_id']);
        $mappedPunches = [];
        $mappedSchedules = [];
        $unmatchedStaff = [];
        $newEmployeesToCreate = [];
        $usedFingerprintIds = Employee::query()
            ->whereNotNull('fingerprint_id')
            ->pluck('fingerprint_id')
            ->map(fn ($identifier) => $this->normalizeEmployeeIdentifier((string) $identifier))
            ->flip();
        foreach ($punches as $punch) {
            $identifier = $punch['fingerprint_id'];
            $employeeName = trim($punch['employee_name'] ?? '');
            $name = $this->normalizeAttendanceName($employeeName, $identifier);
            $employee = $this->resolveAttendanceEmployee($employeeById, $identifier, $employeeName);

            if (! $employee) {
                $idMatches = $employeeById->filter(fn (Employee $candidate) => (
                    ($candidate->fingerprint_id !== null
                        && $this->normalizeEmployeeIdentifier((string) $candidate->fingerprint_id) === $this->normalizeEmployeeIdentifier($identifier))
                    || ($candidate->employee_number !== null
                        && $this->normalizeEmployeeIdentifier((string) $candidate->employee_number) === $this->normalizeEmployeeIdentifier($identifier))
                ));
                $nameMatches = $name === ''
                    ? collect()
                    : $employeeById->filter(fn (Employee $candidate) => $this->normalizeAttendanceName($candidate->full_name, $identifier) === $name);

                $nameExistsInOtherOutlet = $employeeName !== '' && $employeesInOtherOutlets->contains(
                    fn (Employee $candidate) => $this->normalizeAttendanceName($candidate->full_name, $identifier) === $name,
                );
                if ($idMatches->isEmpty() && $nameMatches->isEmpty() && $employeeName !== '' && ! $nameExistsInOtherOutlet) {
                    $newEmployeeKey = $name;
                    if (! isset($newEmployeesToCreate[$newEmployeeKey])) {
                        $newEmployeeId = (string) Str::uuid();
                        $fingerprintId = $usedFingerprintIds->has($this->normalizeEmployeeIdentifier($identifier))
                            ? null
                            : $identifier;
                        if ($fingerprintId !== null) {
                            $usedFingerprintIds->put($this->normalizeEmployeeIdentifier($fingerprintId), true);
                        }
                        $newEmployee = new Employee([
                            'outlet_id' => $validated['import_outlet_id'],
                            'employee_number' => null,
                            'fingerprint_id' => $fingerprintId,
                            'full_name' => $employeeName,
                            'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
                            'daily_base_salary' => 0,
                        ]);
                        $newEmployee->id = $newEmployeeId;
                        $newEmployeesToCreate[$newEmployeeKey] = $newEmployee;
                        $employeeById->put($newEmployeeId, $newEmployee);
                    }

                    $employee = $newEmployeesToCreate[$newEmployeeKey];
                } else {
                    $otherOutletNote = $nameExistsInOtherOutlet ? '; profil terdaftar di outlet lain' : '';
                    $unmatchedStaff[$identifier.'|'.$name] = 'No '.$identifier.' ('.$employeeName.$otherOutletNote.')';

                    continue;
                }
            }
            $mappedPunches[] = [...$punch, 'employee_id' => $employee->id];
        }

        $unmatchedSchedules = [];
        foreach ($shiftSchedules as $schedule) {
            $identifier = $schedule['fingerprint_id'];
            $name = $this->normalizeAttendanceName($schedule['employee_name'], $identifier);
            $employee = $this->resolveAttendanceEmployee($employeeById, $identifier, $schedule['employee_name']);

            if (! $employee) {
                $unmatchedSchedules[$identifier.'|'.$name] = 'No '.$identifier.' ('.$schedule['employee_name'].')';

                continue;
            }
            $mappedSchedules[] = [...$schedule, 'employee_id' => $employee->id];
        }

        foreach ($mappedSchedules as $schedule) {
            $date = Carbon::parse($schedule['date']);
            if ($date->month !== (int) $validated['period_month'] || $date->year !== (int) $validated['period_year']) {
                $filePeriod = $this->monthNames()[$date->month].' '.$date->year;
                $selectedPeriod = $this->monthNames()[(int) $validated['period_month']].' '.$validated['period_year'];

                return back()->withErrors([
                    'file' => "Periode pada sheet Shift adalah {$filePeriod}, sedangkan pilihan import {$selectedPeriod}. Pilih bulan dan tahun yang sama dengan sheet Shift.",
                ]);
            }
        }

        $periodStart = Carbon::create((int) $validated['period_year'], (int) $validated['period_month'], 1)
            ->subMonth()->day(26)->toDateString();
        $periodEnd = Carbon::create((int) $validated['period_year'], (int) $validated['period_month'], 25)
            ->toDateString();
        $outsidePeriodPunchCount = count(array_filter(
            $mappedPunches,
            fn ($punch) => $punch['date'] < $periodStart || $punch['date'] > $periodEnd,
        ));
        $mappedPunches = array_values(array_filter(
            $mappedPunches,
            fn ($punch) => $punch['date'] >= $periodStart && $punch['date'] <= $periodEnd,
        ));
        $employeesWithPeriodData = collect($mappedPunches)
            ->concat($mappedSchedules)
            ->pluck('employee_id')
            ->unique()
            ->all();
        $newEmployeesToCreate = array_filter(
            $newEmployeesToCreate,
            fn (Employee $employee) => in_array($employee->id, $employeesWithPeriodData, true),
        );
        if ($mappedPunches === [] && $outsidePeriodPunchCount > 0) {
            return back()->withErrors([
                'file' => "Punch karyawan ditemukan, tetapi seluruhnya berada di luar periode {$periodStart} sampai {$periodEnd}. Periksa bulan dan tahun yang dipilih.",
            ])->withInput();
        }

        $identifiersByEmployee = collect($mappedPunches)
            ->concat($mappedSchedules)
            ->groupBy('employee_id')
            ->map(fn ($entries) => $entries->pluck('fingerprint_id')->unique()->values());
        $employeesWithMultipleIdentifiers = $identifiersByEmployee
            ->filter(fn ($identifiers) => $identifiers->count() > 1)
            ->count();
        $lockedEmployeeIds = DB::table('payrolls')
            ->whereIn('employee_id', $identifiersByEmployee->keys())
            ->where('period_month', $validated['period_month'])
            ->where('period_year', $validated['period_year'])
            ->whereIn('status', ['approved', 'paid'])
            ->pluck('employee_id')
            ->all();
        if ($lockedEmployeeIds !== []) {
            foreach ($lockedEmployeeIds as $employeeId) {
                $employee = $employeeById->get($employeeId);
                $unmatchedStaff['locked:'.$employeeId] = 'No '.($employee?->fingerprint_id ?: $employee?->employee_number ?: $employeeId)
                    .' ('.$employee?->full_name.'; payroll periode ini sudah disetujui/dibayar)';
            }
            $mappedPunches = array_values(array_filter(
                $mappedPunches,
                fn ($punch) => ! in_array($punch['employee_id'], $lockedEmployeeIds, true),
            ));
            $mappedSchedules = array_values(array_filter(
                $mappedSchedules,
                fn ($schedule) => ! in_array($schedule['employee_id'], $lockedEmployeeIds, true),
            ));
            $identifiersByEmployee = collect($mappedPunches)
                ->concat($mappedSchedules)
                ->groupBy('employee_id')
                ->map(fn ($entries) => $entries->pluck('fingerprint_id')->unique()->values());
        }
        if ($mappedPunches === []) {
            return back()->withErrors([
                'file' => 'Tidak ada log yang dapat diimpor karena tidak ada punch yang cocok dengan profil karyawan: '
                    .implode(', ', array_values($unmatchedStaff))
                    .'. Periksa profil staf. Nomor "No" dari log hanya disimpan otomatis jika punch berhasil dicocokkan.',
            ])->withInput();
        }
        $grouped = collect($mappedPunches)->groupBy(fn ($punch) => $punch['employee_id'].'|'.$punch['date']);
        $clauEmployeeIds = $employeeById
            ->filter(fn (Employee $employee) => $this->isClau($employee)
                && (
                    $employee->outlet_id === $validated['import_outlet_id']
                ))
            ->pluck('id');
        $clauPunchesByDate = $clauEmployeeIds->count() === 1
            ? $grouped
                ->filter(fn ($entries) => $entries[0]['employee_id'] === $clauEmployeeIds->first())
                ->mapWithKeys(fn ($entries) => [
                    $entries[0]['date'] => substr((string) $entries->pluck('time')->sort()->first(), 0, 8),
                ])
            : collect();
        $keyholderToleranceRules = DB::table('attendance_keyholder_tolerances')
            ->where('outlet_id', $validated['import_outlet_id'])
            ->whereBetween('work_date', [$periodStart, $periodEnd])
            ->get()
            ->keyBy('work_date');
        $keyholderPunchesByDate = $keyholderToleranceRules->mapWithKeys(function ($rule, $date) use ($clauPunchesByDate, $validated) {
            $importedPunch = $clauPunchesByDate->get($date);

            return [$date => $rule->manual_punch_time
                ? substr($rule->manual_punch_time, 0, 8)
                : ($importedPunch ?? $this->clauPunchForOutlet($validated['import_outlet_id'], $date))];
        });
        DB::transaction(function () use ($request, $validated, $grouped, $mappedSchedules, $identifiersByEmployee, $employeeById, $newEmployeesToCreate, $clauPunchesByDate, $keyholderToleranceRules, $keyholderPunchesByDate, $policy) {
            $batchId = (string) Str::uuid();
            foreach ($newEmployeesToCreate as $employee) {
                $employee->save();
            }
            DB::table('attendance_imports')->insert([
                'id' => $batchId,
                'original_name' => $request->file('file')->getClientOriginalName(),
                'outlet_id' => $validated['import_outlet_id'],
                'period_month' => $validated['period_month'],
                'period_year' => $validated['period_year'],
                'rows_total' => count($grouped),
                'uploaded_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $candidateEmployeeIds = $identifiersByEmployee->keys()->all();
            if ($candidateEmployeeIds !== []) {
                Employee::query()
                    ->whereIn('id', $candidateEmployeeIds)
                    ->whereNull('outlet_id')
                    ->update([
                        'outlet_id' => $validated['import_outlet_id'],
                        'updated_at' => now(),
                    ]);
                foreach ($candidateEmployeeIds as $employeeId) {
                    $employee = $employeeById->get($employeeId);
                    if ($employee && $employee->outlet_id === null) {
                        $employee->outlet_id = $validated['import_outlet_id'];
                    }
                }
            }
            foreach ($identifiersByEmployee as $employeeId => $identifiers) {
                if ($identifiers->count() !== 1) {
                    continue;
                }
                $fingerprintId = $identifiers->first();
                $normalizedFingerprintId = $this->normalizeEmployeeIdentifier((string) $fingerprintId);
                $fingerprintIdUsedByAnotherEmployee = Employee::query()
                    ->whereNotNull('fingerprint_id')
                    ->where('id', '!=', $employeeId)
                    ->get(['id', 'fingerprint_id'])
                    ->contains(fn (Employee $employee) => $this->normalizeEmployeeIdentifier((string) $employee->fingerprint_id) === $normalizedFingerprintId);
                if ($fingerprintIdUsedByAnotherEmployee) {
                    continue;
                }
                DB::table('employees')
                    ->where('id', $employeeId)
                    ->where(function ($query) {
                        $query->whereNull('fingerprint_id')->orWhere('fingerprint_id', '');
                    })
                    ->update([
                        'fingerprint_id' => $fingerprintId,
                        'updated_at' => now(),
                    ]);
            }
            if ($mappedSchedules !== []) {
                $blockedScheduleKeys = DB::table('staff_schedules')
                    ->whereIn('employee_id', collect($mappedSchedules)->pluck('employee_id')->unique())
                    ->whereIn('approval_status', ['draft', 'pending', 'rejected'])
                    ->get(['employee_id', 'work_date'])
                    ->mapWithKeys(fn ($schedule) => [$schedule->employee_id.'|'.$schedule->work_date => true]);
                $scheduleRows = collect($mappedSchedules)
                    ->reject(fn ($schedule) => $blockedScheduleKeys->has($schedule['employee_id'].'|'.$schedule['date']))
                    ->map(fn ($schedule) => [
                        'id' => (string) Str::uuid(),
                        'employee_id' => $schedule['employee_id'],
                        'work_date' => $schedule['date'],
                        'shift_code' => $schedule['shift_code'],
                        'cashier_count' => $schedule['cashier_count'],
                        'warehouse_duty' => $schedule['warehouse_duty'],
                        'overtime_schedule_generated' => false,
                        'created_by' => $request->user()->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])
                    ->all();
                if ($scheduleRows !== []) {
                    DB::table('staff_schedules')->upsert(
                        $scheduleRows,
                        ['employee_id', 'work_date'],
                        ['shift_code', 'cashier_count', 'warehouse_duty', 'overtime_schedule_generated', 'updated_at'],
                    );
                }
            }
            foreach ($grouped as $entries) {
                $employee = $employeeById->get($entries[0]['employee_id']);
                $date = $entries[0]['date'];
                $times = $entries->pluck('time')->sort()->values();
                $schedule = DB::table('staff_schedules')
                    ->where('employee_id', $employee->id)
                    ->where('work_date', $date)
                    ->where('approval_status', 'approved')
                    ->first();
                $existingLog = DB::table('attendance_logs')->where('employee_id', $employee->id)->where('work_date', $date)->first();
                if ($existingLog?->manual_adjusted_at) {
                    continue;
                }
                $workedShiftCode = $this->resolveWorkedShiftCode(
                    $schedule?->shift_code,
                    $existingLog?->verified_shift_code,
                    $times,
                    $employee,
                );
                $start = $this->shiftStart($workedShiftCode, $employee->outlet_id);
                $exceptionRequest = DB::table('attendance_exceptions')
                    ->where('employee_id', $employee->id)
                    ->where('work_date', $date)
                    ->where('status', 'approved')
                    ->whereNotNull('decided_at')
                    ->orderByDesc('decided_at')
                    ->first();
                $exceptionConfirmed = (bool) (
                    $exceptionRequest
                    && $start
                    && Carbon::parse($exceptionRequest->decided_at)->lt(Carbon::parse($date.' '.$start))
                );
                $firstTime = substr((string) $times->first(), 0, 5);
                $lateMinutes = $start && $times->count() >= 2
                    ? $this->minutesAfterShiftStart($date, $start, $firstTime)
                    : 0;
                $openingClauPunch = $this->isAufa($employee) && $workedShiftCode === '1'
                    ? $clauPunchesByDate->get($date)
                    : null;
                $keyholderRule = $keyholderToleranceRules->get($date);
                $keyholderPunch = $keyholderPunchesByDate->get($date);
                $keyholderGraceApplied = $keyholderRule !== null
                    && $workedShiftCode === '1'
                    && $keyholderPunch !== null
                    && $this->minutesAfterShiftStart($date, '06:30', $keyholderPunch) > 0
                    && ! $exceptionConfirmed;
                $openingGraceApplied = $keyholderGraceApplied
                    || ($keyholderRule === null && $openingClauPunch !== null && $lateMinutes > 0 && ! $exceptionConfirmed);
                if ($keyholderGraceApplied) {
                    $lateMinutes = $policy->keyholderLateMinutes($firstTime);
                } elseif ($openingGraceApplied) {
                    $lateMinutes = $this->lateMinutesAfterOpeningGrace($date, $start, $firstTime, $openingClauPunch);
                }
                if ($keyholderGraceApplied && $keyholderRule->manual_punch_time !== null) {
                    $lateMinutes = 0;
                }
                $shiftMismatch = $times->count() >= 2
                    && $workedShiftCode === null
                    && ! in_array($schedule?->shift_code, ['OFF', 'IZIN', 'CUTI'], true);
                $fingerCount = $times->count();
                $exception = $policy->evaluateLateMinutes($lateMinutes, $exceptionConfirmed);
                DB::table('attendance_logs')->updateOrInsert(
                    ['employee_id' => $employee->id, 'work_date' => $date],
                    [
                        'id' => $existingLog?->id ?? (string) Str::uuid(),
                        'attendance_import_id' => $batchId,
                        'punches' => json_encode($times->all(), JSON_THROW_ON_ERROR),
                        'finger_count' => $fingerCount,
                        'late_minutes' => $lateMinutes,
                        'work_hours' => $fingerCount >= 2 ? 8 : 4,
                        'absence_status' => $fingerCount === 1 ? 'forgot_finger' : 'present',
                        'exception_type' => $exceptionConfirmed
                            ? $exceptionRequest->exception_type
                            : ($keyholderGraceApplied ? 'keyholder_delay' : ($openingGraceApplied ? 'opening_delay' : ($shiftMismatch ? 'shift_mismatch' : null))),
                        'exception_confirmed' => $exceptionConfirmed || ($openingGraceApplied && $lateMinutes === 0),
                        'exception_evidence_path' => $exceptionConfirmed ? $exceptionRequest->evidence_path : null,
                        'exception_confirmed_by' => $exceptionConfirmed ? $exceptionRequest->decided_by : null,
                        'makeup_minutes' => $exception['make_up_minutes'],
                        'penalty_amount' => 0,
                        'warning_suggestion' => $lateMinutes > 30 ? 'SP1' : null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                );
            }
            $this->createAutomaticWarningSuggestions(
                collect($grouped)->map(fn ($entries) => $entries[0]['employee_id'])->unique()->all(),
                $validated['period_month'],
                $validated['period_year'],
                $policy,
            );
        });
        $this->synchronizePayrollPeriod(
            $request->user()->id,
            (int) $validated['period_month'],
            (int) $validated['period_year'],
            $policy,
            outletIds: [$validated['import_outlet_id']],
        );
        $skippedStaff = array_values(array_unique([
            ...array_values($unmatchedStaff),
            ...array_values($unmatchedSchedules),
        ]));
        $skippedSummary = $skippedStaff === []
            ? ''
            : ' Data yang dilewati (tidak cocok/terkunci): '.implode(', ', array_slice($skippedStaff, 0, 8))
                .(count($skippedStaff) > 8 ? ' dan '.(count($skippedStaff) - 8).' lainnya.' : '.')
                .' Lengkapi profil untuk mengimpor data tersebut.';
        if ($outsidePeriodPunchCount > 0) {
            $skippedSummary .= " {$outsidePeriodPunchCount} punch di luar rentang {$periodStart} sampai {$periodEnd} tidak disertakan.";
        }
        $createdProfileSummary = count($newEmployeesToCreate) > 0
            ? ' '.count($newEmployeesToCreate).' profil sementara staf baru dibuat di outlet terpilih.'
            : '';
        $identifierSummary = $employeesWithMultipleIdentifiers > 0
            ? ' ID fingerprint tidak diubah untuk '.$employeesWithMultipleIdentifiers.' profil dengan beberapa nomor mesin.'
            : '';

        return redirect()->route('hr.operations.index', [
            'module' => 'attendance',
            'month' => $validated['period_month'],
            'year' => $validated['period_year'],
            'import_outlet_id' => $validated['import_outlet_id'],
        ])->with('success', 'File presensi berhasil diimpor untuk staf yang cocok dengan profil di outlet terpilih dan payroll draft disinkronkan otomatis.'
            .' Profil outlet lain tidak dipindahkan. Komponen manual tetap dipertahankan.'
            .$createdProfileSummary
            .$identifierSummary
            .$skippedSummary);
    }

    private function issueWarning(
        Request $request,
        AttendancePolicyService $policy,
        EmailNotificationService $emailNotifications,
    ): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => 'required|uuid',
            'reason_type' => ['required', Rule::in(['lateness', 'repeated_violation', 'theft', 'other'])],
            'reason' => 'required|string|max:5000',
            'issued_at' => 'required|date',
            'signed_form' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:10240',
        ]);
        $employee = $this->employeesFor($request->user())->whereKey($validated['employee_id'])->firstOrFail();
        $issuedAt = Carbon::parse($validated['issued_at'])->startOfDay();
        $signedFormPath = $request->file('signed_form')?->store('warning-letters', 'public');
        $isSupervisorSubmission = $request->user()->role === User::ROLE_SUPERVISOR;
        $warningId = (string) Str::uuid();
        $level = DB::transaction(function () use ($validated, $issuedAt, $signedFormPath, $employee, $request, $isSupervisorSubmission, $warningId) {
            DB::table('employees')->where('id', $employee->id)->lockForUpdate()->first();
            $nextLevel = $this->nextWarningLevel($employee->id, lock: true, includePending: $isSupervisorSubmission);
            $this->rejectOperationIf(
                $nextLevel === null,
                'Karyawan sudah mencapai batas maksimal SP3.',
            );
            $level = $validated['reason_type'] === 'theft' ? 3 : $nextLevel;
            $this->rejectOperationIf($level === null, 'Urutan SP tidak valid.');
            $previousEmploymentStatus = $employee->employment_status;
            $previousResignedAt = $employee->resigned_at?->toDateString();
            $previousUserRole = $employee->user?->role;
            $previousUserActive = $employee->user?->is_active;
            DB::table('warning_letters')->insert([
                'id' => $warningId,
                'employee_id' => $employee->id,
                'level' => $level,
                'reason_type' => $validated['reason_type'],
                'source' => 'manual',
                'reason' => $validated['reason'],
                'issued_at' => $issuedAt->toDateString(),
                'expires_at' => $level === 3
                    ? $issuedAt->toDateString()
                    : $issuedAt->copy()->addMonthNoOverflow()->subDay()->toDateString(),
                'status' => $isSupervisorSubmission ? 'pending' : 'issued',
                'issued_by' => $isSupervisorSubmission ? null : $request->user()->id,
                'created_by' => $request->user()->id,
                'signed_form_path' => $signedFormPath,
                'termination_previous_status' => $level === 3 ? $previousEmploymentStatus : null,
                'termination_previous_resigned_at' => $level === 3 ? $previousResignedAt : null,
                'termination_previous_user_role' => $level === 3 ? $previousUserRole : null,
                'termination_previous_user_active' => $level === 3 ? $previousUserActive : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($level === 3 && ! $isSupervisorSubmission) {
                $this->terminateEmployeeForSp3($employee, $issuedAt);
            }

            return $level;
        });
        if (! $isSupervisorSubmission) {
            $this->resynchronizeDraftPayrollsForEmployee($employee->id, $request->user()->id, $policy);
        }

        $response = $isSupervisorSubmission
            ? back()->with('success', "Pengajuan SP{$level} terkirim dan menunggu persetujuan Manajer.")
            : back()->with('success', "SP{$level} diterbitkan dan payroll draft disinkronkan.");
        if ($isSupervisorSubmission) {
            $emailSent = $emailNotifications->sendWorkflowNotification(
                $this->managerAndAdminRecipients(),
                'warning_submitted',
                'Pengajuan SP menunggu keputusan Manager',
                $request->user()->name.' mengajukan surat peringatan untuk diperiksa.',
                route('hr.operations.index', ['module' => 'warnings']),
                'Buka menu SP & KPI',
                [
                    'Nama staf' => $employee->full_name,
                    'Tingkat SP' => 'SP'.(int) $level,
                    'Alasan' => $validated['reason'],
                    'Tanggal pengajuan' => $issuedAt->format('d/m/Y'),
                ],
                ['warning_id' => $warningId],
            );

            return $this->withEmailWarning($response, $emailSent);
        }

        return $response;
    }

    private function generatePayroll(Request $request, AttendancePolicyService $policy): RedirectResponse
    {
        $validated = $request->validate([
            'period_month' => 'required|integer|between:1,12',
            'period_year' => 'required|integer|between:2020,2100',
        ]);
        $lockedPayrolls = DB::table('payrolls')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->where('payrolls.period_month', $validated['period_month'])
            ->where('payrolls.period_year', $validated['period_year'])
            ->whereIn('payrolls.status', ['approved', 'paid']);
        if ($request->user()->role === User::ROLE_SUPERVISOR) {
            $lockedPayrolls->whereIn('employees.outlet_id', $this->scheduleOutletIds($request->user()));
        }

        if ($lockedPayrolls->exists()) {
            return back()->withErrors([
                'period_month' => 'Periode ini memiliki payroll yang sudah disetujui atau dibayar. Data final tidak dapat dihitung ulang.',
            ])->withInput();
        }

        $this->synchronizePayrollPeriod(
            $request->user()->id,
            (int) $validated['period_month'],
            (int) $validated['period_year'],
            $policy,
            outletIds: $request->user()->role === User::ROLE_SUPERVISOR
                ? $this->scheduleOutletIds($request->user())
                : null,
        );

        return redirect()->route('hr.operations.index', ['module' => 'payroll', ...$validated])
            ->with('success', 'Draft payroll disinkronkan dari presensi dan jadwal. Bonus, kasbon, dan potongan bahan tetap perlu diverifikasi sebelum approval.');
    }

    private function importKpi(Request $request, KpiImportService $kpiImport): RedirectResponse
    {
        $validated = $request->validate([
            'request_type' => ['required', Rule::in(['kpi_import'])],
            'evaluation_type' => ['required', Rule::in(['crew', 'leader', 'spv'])],
            'import_outlet_id' => [
                'required',
                'string',
                'exists:outlets,id',
                Rule::in($this->scheduleOutletIds($request->user())),
            ],
            'kpi_file' => 'required|file|max:20480|extensions:csv,xls,xlsx',
            'create_missing_profiles' => 'sometimes|boolean',
        ]);
        $file = $request->file('kpi_file');
        $parsed = $kpiImport->parse(
            $file,
            $validated['evaluation_type'],
            $validated['import_outlet_id'],
            $request->user(),
            $request->boolean('create_missing_profiles'),
        );
        $existingImport = DB::table('kpi_imports')
            ->where('outlet_id', $validated['import_outlet_id'])
            ->where('evaluation_type', $validated['evaluation_type'])
            ->first();
        $affectedPeriods = $existingImport
            ? DB::table('kpi_evaluations')
                ->where('kpi_import_id', $existingImport->id)
                ->get(['period_month', 'period_year'])
                ->map(fn ($row) => ['month' => (int) $row->period_month, 'year' => (int) $row->period_year])
                ->all()
            : [];
        $importId = $existingImport?->id ?? (string) Str::uuid();
        $now = now();

        $createdProfilesCount = DB::transaction(function () use ($validated, $request, $file, $parsed, $existingImport, $importId, $now) {
            $missingEmployeeIds = [];
            foreach ($parsed['missing_employees'] as $key => $missingEmployee) {
                $employee = Employee::create([
                    'outlet_id' => $validated['import_outlet_id'],
                    'division_id' => $missingEmployee['division_id'],
                    'full_name' => $missingEmployee['name'],
                    'position' => 'crew',
                    'employment_status' => Employee::STATUS_PENDING_ASSIGNMENT,
                    'daily_base_salary' => 0,
                ]);
                $missingEmployeeIds[$key] = $employee->id;
            }

            $importValues = [
                'outlet_id' => $validated['import_outlet_id'],
                'evaluation_type' => $validated['evaluation_type'],
                'uploaded_by' => $request->user()->id,
                'original_name' => $file->getClientOriginalName(),
                'file_hash' => hash_file('sha256', $file->getRealPath()),
                'rows_imported' => count($parsed['rows']),
                'updated_at' => $now,
            ];
            if ($existingImport) {
                DB::table('kpi_imports')->where('id', $importId)->update($importValues);
                DB::table('kpi_evaluations')->where('kpi_import_id', $importId)->delete();
            } else {
                DB::table('kpi_imports')->insert([
                    'id' => $importId,
                    ...$importValues,
                    'created_at' => $now,
                ]);
            }

            foreach (array_chunk($parsed['rows'], 250) as $chunk) {
                DB::table('kpi_evaluations')->insert(array_map(
                    function (array $row) use ($missingEmployeeIds, $importId, $now) {
                        if ($row['employee_id'] === null) {
                            $row['employee_id'] = $missingEmployeeIds[$row['employee_key']];
                            unset($row['employee_key']);
                        }

                        return [
                            'id' => (string) Str::uuid(),
                            'kpi_import_id' => $importId,
                            ...$row,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    },
                    $chunk,
                ));
            }

            return count($missingEmployeeIds);
        });

        $periods = collect([...$affectedPeriods, ...$parsed['periods']])
            ->unique(fn (array $period) => $period['year'].'-'.$period['month'])
            ->values();
        $this->synchronizeKpiPayrollScores(
            $validated['import_outlet_id'],
            $validated['evaluation_type'],
            $periods->all(),
        );

        $latestPeriod = collect($parsed['periods'])
            ->sortBy(fn (array $period) => $period['year'] * 12 + $period['month'])
            ->last();

        return redirect()->route('hr.operations.index', [
            'module' => 'payroll',
            'month' => $latestPeriod['month'],
            'year' => $latestPeriod['year'],
            'outlet_id' => $validated['import_outlet_id'],
        ])->with('success', count($parsed['rows']).' respons KPI '.strtoupper($validated['evaluation_type'])
            .' berhasil diimpor. Skor pada payroll draft yang sudah ada dihitung dari rata-rata respons, dibulatkan ke bilangan terdekat.'
            .($createdProfilesCount > 0
                ? " {$createdProfilesCount} profil Crew sementara dibuat dengan status belum ditentukan dan gaji Rp0; profil ini belum masuk perhitungan payroll."
                : ''));
    }

    /**
     * @param  list<array{month: int, year: int}>  $periods
     */
    private function synchronizeKpiPayrollScores(string $outletId, string $evaluationType, array $periods): void
    {
        $maxScore = match ($evaluationType) {
            'crew' => 30,
            'leader' => 35,
            'spv' => 25,
        };
        $employeeQuery = DB::table('employees')->where('outlet_id', $outletId);
        match ($evaluationType) {
            'crew' => $employeeQuery->whereRaw('LOWER(position) = ?', ['crew']),
            'leader' => $employeeQuery->where(function ($query) {
                $query->whereRaw('LOWER(position) = ?', ['leader'])
                    ->orWhereRaw('LOWER(position) LIKE ?', ['leader %']);
            }),
            'spv' => $employeeQuery->whereRaw('LOWER(position) = ?', ['spv']),
        };
        $employeeIds = $employeeQuery->pluck('id');
        if ($employeeIds->isEmpty()) {
            return;
        }

        foreach ($periods as $period) {
            $scores = DB::table('kpi_evaluations')
                ->join('kpi_imports', 'kpi_imports.id', '=', 'kpi_evaluations.kpi_import_id')
                ->where('kpi_imports.outlet_id', $outletId)
                ->where('kpi_imports.evaluation_type', $evaluationType)
                ->where('kpi_evaluations.period_month', $period['month'])
                ->where('kpi_evaluations.period_year', $period['year'])
                ->whereIn('kpi_evaluations.employee_id', $employeeIds)
                ->selectRaw('kpi_evaluations.employee_id, AVG(kpi_evaluations.score) as average_score')
                ->groupBy('kpi_evaluations.employee_id')
                ->get()
                ->keyBy('employee_id');
            $payrolls = DB::table('payrolls')
                ->whereIn('employee_id', $employeeIds)
                ->where('period_month', $period['month'])
                ->where('period_year', $period['year'])
                ->where('status', 'draft')
                ->get(['id', 'employee_id']);

            foreach ($payrolls as $payroll) {
                $average = $scores->get($payroll->employee_id)?->average_score;
                DB::table('payrolls')->where('id', $payroll->id)->update([
                    'kpi_score' => $average === null ? null : (int) round((float) $average, 0, PHP_ROUND_HALF_UP),
                    'kpi_max_score' => $maxScore,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function ensurePayrollDraftsForPeriod(
        string $userId,
        int $month,
        int $year,
        AttendancePolicyService $policy,
        ?array $outletIds = null,
    ): void {
        $cutoffDate = Carbon::create($year, $month, 25)->toDateString();
        $hasAttendance = DB::table('attendance_logs')
            ->join('employees', 'employees.id', '=', 'attendance_logs.employee_id')
            ->whereIn('employees.employment_status', [
                Employee::STATUS_TRAINING,
                Employee::STATUS_CONTRACT,
                Employee::STATUS_RESIGNED,
            ])
            ->when($outletIds !== null, fn ($query) => $query->whereIn('employees.outlet_id', $outletIds))
            ->whereDate('attendance_logs.work_date', '>=', Carbon::create($year, $month, 1)->toDateString())
            ->whereDate('attendance_logs.work_date', '<=', $cutoffDate)
            ->exists();

        $lockedPayrolls = DB::table('payrolls')
            ->join('employees', 'employees.id', '=', 'payrolls.employee_id')
            ->where('payrolls.period_month', $month)
            ->where('payrolls.period_year', $year)
            ->whereIn('payrolls.status', ['approved', 'paid']);
        if ($outletIds !== null) {
            $lockedPayrolls->whereIn('employees.outlet_id', $outletIds);
        }
        if (! $hasAttendance || $lockedPayrolls->exists()) {
            return;
        }

        $this->synchronizePayrollPeriod($userId, $month, $year, $policy, outletIds: $outletIds);
    }

    private function synchronizePayrollPeriod(
        string $userId,
        int $month,
        int $year,
        AttendancePolicyService $policy,
        ?array $outletIds = null,
    ): void {
        $employees = Employee::with(['division', 'outlet'])->whereIn('employment_status', [
            Employee::STATUS_TRAINING,
            Employee::STATUS_CONTRACT,
            Employee::STATUS_RESIGNED,
        ])->when($outletIds !== null, fn ($query) => $query->whereIn('outlet_id', $outletIds))->get();
        $periodStart = Carbon::create($year, $month, 1)->toDateString();
        $periodEnd = Carbon::create($year, $month, 25)->toDateString();
        $attendanceEnd = Carbon::parse($periodEnd)->greaterThan(today())
            ? today()->toDateString()
            : $periodEnd;
        $employeeIds = $employees->pluck('id');
        $attendanceByEmployee = DB::table('attendance_logs')->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$periodStart, $attendanceEnd])->get()->groupBy('employee_id');
        $schedulesByEmployee = DB::table('staff_schedules')->whereIn('employee_id', $employeeIds)
            ->whereBetween('work_date', [$periodStart, $attendanceEnd])
            ->where('approval_status', 'approved')
            ->get()->groupBy('employee_id');
        $approvedReplacementRequests = DB::table('leave_requests')->whereIn('replacement_employee_id', $employeeIds)
            ->where('status', 'approved')->whereBetween('requested_date', [$periodStart, $periodEnd])
            ->get()->groupBy(fn ($leave) => $leave->replacement_employee_id.'|'.$leave->requested_date);
        $periodBonusOverrides = DB::table('employee_bonus_periods')
            ->where('period_month', $month)
            ->where('period_year', $year)
            ->whereIn('employee_id', $employeeIds)
            ->pluck('amount', 'employee_id');
        $employeesById = $employees->keyBy('id');
        $this->createAutomaticWarningSuggestions($employeeIds->all(), $month, $year, $policy);

        foreach ($employees as $employee) {
            $existingPayroll = DB::table('payrolls')
                ->where('employee_id', $employee->id)
                ->where('period_month', $month)
                ->where('period_year', $year)
                ->first();
            if ($existingPayroll && in_array($existingPayroll->status, ['approved', 'paid'], true)) {
                continue;
            }

            $monthLogs = $attendanceByEmployee->get($employee->id, collect());
            $schedules = $schedulesByEmployee->get($employee->id, collect());
            $scheduledDates = $schedules->whereNotIn('shift_code', ['OFF', 'IZIN', 'CUTI'])->pluck('work_date');
            $dailySalary = $employee->daily_base_salary;
            $overtimeMinutes = 0;
            $overtimeShifts = 0;
            $overtimeShiftPay = 0;
            $overtimeShiftRates = [];
            foreach ($monthLogs as $log) {
                $schedule = $schedules->firstWhere('work_date', $log->work_date);
                $times = collect(json_decode($log->punches, true, flags: JSON_THROW_ON_ERROR))
                    ->map(fn ($time) => substr((string) $time, 0, 8))
                    ->filter()
                    ->sort()
                    ->values();
                if ($times->count() < 2) {
                    continue;
                }

                $overtimeShiftCode = $schedule?->overtime_shift_code;
                $replacement = $overtimeShiftCode
                    ? $employeesById->get($schedule->overtime_replacement_employee_id)
                    : null;
                if (! $overtimeShiftCode) {
                    $replacementRequests = $approvedReplacementRequests->get($employee->id.'|'.$log->work_date, collect());
                    if ($replacementRequests->count() === 1) {
                        $replacementRequest = $replacementRequests->first();
                        $candidate = $employeesById->get($replacementRequest->employee_id);
                        if ($candidate && ! $attendanceByEmployee->get($candidate->id, collect())->contains('work_date', $log->work_date)) {
                            $overtimeShiftCode = $this->inferShiftCodeFromPunches(
                                $times->first(),
                                $times->last(),
                                $employee,
                            );
                            $replacement = $overtimeShiftCode ? $candidate : null;
                        }
                    }
                }
                $scheduledStart = $this->shiftStart($schedule?->shift_code, $employee->outlet_id);
                $punchStartMatchesSchedule = $scheduledStart !== null
                    && abs($this->timeInMinutes($scheduledStart) - $this->timeInMinutes($times->first())) <= 60;
                $workedShiftCode = $this->resolveWorkedShiftCode(
                    $schedule?->shift_code,
                    $log->verified_shift_code ?? null,
                    $times,
                    $employee,
                );
                if (! $overtimeShiftCode && (
                    in_array($schedule?->shift_code, ['OFF', 'IZIN', 'CUTI'], true)
                    || ! $punchStartMatchesSchedule
                )) {
                    $potentialReplacements = $employees->filter(function (Employee $candidate) use (
                        $employee,
                        $log,
                        $times,
                        $attendanceByEmployee,
                        $schedulesByEmployee,
                    ): bool {
                        if ($candidate->id === $employee->id
                            || $candidate->outlet_id !== $employee->outlet_id
                            || $candidate->division_id !== $employee->division_id
                            || $attendanceByEmployee->get($candidate->id, collect())->contains('work_date', $log->work_date)) {
                            return false;
                        }

                        $candidateSchedule = $schedulesByEmployee->get($candidate->id, collect())
                            ->firstWhere('work_date', $log->work_date);
                        $candidateStart = $this->shiftStart($candidateSchedule?->shift_code, $candidate->outlet_id);
                        $candidateEnd = $this->shiftEnd($candidateSchedule?->shift_code, $candidate->outlet?->code);

                        return $candidateStart !== null
                            && $candidateEnd !== null
                            && abs($this->timeInMinutes($candidateStart) - $this->timeInMinutes($times->first())) <= 60
                            && $this->timeInMinutes($times->last()) >= $this->timeInMinutes($candidateEnd) - 30;
                    })->values();
                    if ($potentialReplacements->count() === 1) {
                        $replacement = $potentialReplacements->first();
                        $replacementSchedule = $schedulesByEmployee->get($replacement->id, collect())
                            ->firstWhere('work_date', $log->work_date);
                        $overtimeShiftCode = $replacementSchedule->shift_code;
                    }
                }
                if ($overtimeShiftCode && $replacement) {
                    $overtimeShifts++;
                    $overtimeShiftPay += (int) $replacement->daily_base_salary;
                    $overtimeShiftRates[] = (int) $replacement->daily_base_salary;
                }

                $shiftEnds = collect([
                    $this->shiftEnd($workedShiftCode, $employee->outlet?->code),
                    $this->shiftEnd($overtimeShiftCode, $employee->outlet?->code),
                ])->filter()->sort()->values();
                $shiftEnd = $shiftEnds->last();
                if (! $shiftEnd) {
                    continue;
                }
                $clockOut = Carbon::parse($log->work_date.' '.$times->last());
                $scheduledEnd = Carbon::parse($log->work_date.' '.$shiftEnd);
                $afterShiftMinutes = $clockOut->greaterThan($scheduledEnd)
                    ? (int) $scheduledEnd->diffInMinutes($clockOut)
                    : 0;
                $overtimeMinutes += max(0, $afterShiftMinutes - (int) $log->makeup_minutes);
            }
            $overtimeHours = round($overtimeMinutes / 60, 2);
            $overtimeManual = (bool) ($existingPayroll->overtime_manual ?? false);
            if ($overtimeManual) {
                $overtimeShifts = (int) $existingPayroll->overtime_shifts;
                $overtimeShiftRate = (int) $existingPayroll->overtime_shift_rate;
                $overtimeShiftPay = (int) $existingPayroll->overtime_shift_pay;
                $overtimeMinutes = (int) $existingPayroll->overtime_minutes;
                $overtimeHours = (float) $existingPayroll->overtime_hours;
            }
            $loggedDates = $monthLogs->pluck('work_date');
            $alphaCount = $scheduledDates->diff($loggedDates)->count();
            $monthlyLate = $monthLogs->where('exception_confirmed', false)->pluck('late_minutes')->map(fn ($minutes) => (int) $minutes)->all();
            $fingerViolations = $monthLogs->where('absence_status', 'forgot_finger')->count();
            $hasAlpha = $alphaCount > 0;
            $policyResult = $policy->evaluateMonth($monthlyLate, $fingerViolations, $hasAlpha);
            $periodStart = Carbon::create($year, $month, 1)->toDateString();
            $periodEnd = Carbon::create($year, $month, 25)->toDateString();
            $activeWarnings = DB::table('warning_letters')->where('employee_id', $employee->id)->where('status', 'issued')
                ->whereDate('issued_at', '<=', $periodEnd)
                ->whereDate('expires_at', '>=', $periodStart)
                ->get(['level']);
            $presentDays = $monthLogs->whereIn('absence_status', ['present', 'forgot_finger'])->count();
            $payrollWorkDays = (int) ($existingPayroll->work_days ?? 27);
            $fingerDeduction = 0;
            $warningDeduction = $activeWarnings->contains('level', 2) ? 200_000 : 0;
            $overtimeShiftRate = count(array_unique($overtimeShiftRates)) === 1 ? $overtimeShiftRates[0] : 0;
            $bonus = $periodBonusOverrides->has($employee->id)
                ? (int) $periodBonusOverrides->get($employee->id)
                : (($existingPayroll && (bool) ($existingPayroll->bonus_manual ?? false))
                    ? (int) $existingPayroll->bonus
                    : (int) $employee->default_bonus);
            $payableBonus = $activeWarnings->isNotEmpty() ? 0 : $bonus;
            $materialDeduction = (int) ($existingPayroll->material_deduction ?? 0);
            $cashAdvance = (int) ($existingPayroll->cash_advance ?? 0);
            $position = mb_strtolower(trim((string) $employee->position));
            $kpiType = $position === 'spv'
                ? 'spv'
                : (($position === 'leader' || str_starts_with($position, 'leader ')) ? 'leader' : 'crew');
            $kpiAggregate = DB::table('kpi_evaluations')
                ->join('kpi_imports', 'kpi_imports.id', '=', 'kpi_evaluations.kpi_import_id')
                ->where('kpi_imports.evaluation_type', $kpiType)
                ->where('kpi_evaluations.employee_id', $employee->id)
                ->where('kpi_evaluations.period_month', $month)
                ->where('kpi_evaluations.period_year', $year)
                ->selectRaw('AVG(kpi_evaluations.score) as average_score, COUNT(*) as response_count')
                ->first();
            $kpiScore = (int) $kpiAggregate->response_count > 0
                ? (int) round((float) $kpiAggregate->average_score, 0, PHP_ROUND_HALF_UP)
                : null;
            $kpiMaxScore = match ($kpiType) {
                'leader' => 35,
                'spv' => 25,
                default => 30,
            };
            $overtimePay = (int) round($overtimeMinutes * $dailySalary / 480);
            $gross = max(0, ($payrollWorkDays * $dailySalary) + $overtimeShiftPay + $overtimePay + $payableBonus);
            $deductions = $fingerDeduction + $policyResult['penalty'] + $warningDeduction + $materialDeduction + $cashAdvance;
            $status = 'draft';
            $notes = $existingPayroll->notes ?? null;
            if ($existingPayroll === null) {
                $notes = $policyResult['warning'] ? 'Perlu review SP'.$policyResult['warning'].' dari rekap presensi.' : null;
                if ($alphaCount > 0) {
                    $notes = trim(($notes ? $notes.' ' : '')."{$alphaCount} hari alpha terjadwal; perlu review SP1.");
                }
            }
            if ($employee->employment_status === Employee::STATUS_RESIGNED && $employee->resigned_at
                && Carbon::parse($employee->resigned_at)->isSameMonth(Carbon::create($year, $month, 1))) {
                $exitDay = Carbon::parse($employee->resigned_at)->day;
                if ($exitDay < 15) {
                    $gross = 0;
                    if ($existingPayroll === null) {
                        $notes = trim(($notes ? $notes.' ' : '').'Pemberhentian sebelum tanggal 15: gaji tidak dibayarkan.');
                    }
                } else {
                    $gross = (int) floor($gross / 2);
                    if ($existingPayroll === null) {
                        $notes = trim(($notes ? $notes.' ' : '').'Pemberhentian setelah tanggal 15: pembayaran gaji 50%.');
                    }
                }
            }
            $payrollValues = [
                'work_days' => $payrollWorkDays,
                'daily_salary' => $dailySalary,
                'overtime_shifts' => $overtimeShifts,
                'overtime_shift_rate' => $overtimeShiftRate,
                'overtime_shift_pay' => $overtimeShiftPay,
                'overtime_hours' => $overtimeHours,
                'overtime_minutes' => $overtimeMinutes,
                'overtime_manual' => $overtimeManual,
                'bonus' => $bonus,
                'finger_violations' => $fingerViolations,
                'finger_deduction' => $fingerDeduction,
                'late_count' => $policyResult['late_count'],
                'late_deduction' => $policyResult['penalty'],
                'material_deduction' => $materialDeduction,
                'cash_advance' => $cashAdvance,
                'warning_deduction' => $warningDeduction,
                'kpi_score' => $kpiScore,
                'kpi_max_score' => $kpiMaxScore,
                'gross_total' => (int) $gross,
                'deduction_total' => $deductions,
                'net_total' => max(0, (int) $gross - $deductions),
                'notes' => $notes,
                'status' => $status,
                'generated_by' => $userId,
                'updated_at' => now(),
            ];
            if ($existingPayroll) {
                DB::table('payrolls')->where('id', $existingPayroll->id)->update($payrollValues);
            } else {
                $newPayroll = [
                    'id' => (string) Str::uuid(),
                    'employee_id' => $employee->id,
                    'period_month' => $month,
                    'period_year' => $year,
                    ...$payrollValues,
                    'approved_by' => null,
                    'approved_at' => null,
                    'created_at' => now(),
                ];
                DB::table('payrolls')->insertOrIgnore($newPayroll);
            }
        }
    }

    private function updatePayroll(Request $request, AttendancePolicyService $policy): RedirectResponse
    {
        $validated = $request->validate([
            'payroll_id' => 'required|uuid|exists:payrolls,id',
            'overtime_manual' => 'sometimes|boolean',
            'overtime_shifts' => 'required_if:overtime_manual,1|nullable|integer|min:0|max:100',
            'overtime_shift_rate' => 'required_if:overtime_manual,1|nullable|integer|min:0|max:1000000000',
            'overtime_hours' => 'required_if:overtime_manual,1|nullable|numeric|min:0|max:744',
            'work_days' => 'required|integer|min:0|max:100',
            'daily_salary' => 'required|integer|min:0|max:1000000000',
            'bonus' => 'required|integer|min:0',
            'finger_violations' => 'required|integer|min:0|max:100',
            'finger_deduction' => 'required|integer|min:0',
            'late_count' => 'required|integer|min:0|max:100',
            'late_deduction' => 'required|integer|min:0',
            'material_deduction' => 'required|integer|min:0',
            'cash_advance' => 'required|integer|min:0',
            'warning_deduction' => 'required|integer|min:0',
            'notes' => 'nullable|string|max:5000',
        ]);
        $query = DB::table('payrolls')->where('id', $validated['payroll_id'])->where('status', 'draft');
        if ($request->user()->role === User::ROLE_SUPERVISOR) {
            $query->whereIn('employee_id', Employee::query()
                ->whereIn('outlet_id', $this->scheduleOutletIds($request->user()))
                ->select('id'));
        }
        $payroll = $query->first();
        abort_unless($payroll, 403, 'Hanya payroll berstatus draft yang dapat diedit.');
        $overtimeManual = (bool) ($validated['overtime_manual'] ?? false);
        if ($overtimeManual) {
            $overtimeShifts = (int) $validated['overtime_shifts'];
            $overtimeShiftRate = (int) $validated['overtime_shift_rate'];
            $overtimeShiftPay = $overtimeShifts * $overtimeShiftRate;
            $overtimeHours = round((float) $validated['overtime_hours'], 2);
            $overtimeMinutes = (int) round($overtimeHours * 60);
            $payroll->overtime_shifts = $overtimeShifts;
            $payroll->overtime_shift_rate = $overtimeShiftRate;
            $payroll->overtime_shift_pay = $overtimeShiftPay;
            $payroll->overtime_hours = $overtimeHours;
            $payroll->overtime_minutes = $overtimeMinutes;
        } else {
            DB::table('payrolls')->where('id', $payroll->id)->update([
                'overtime_manual' => false,
                'updated_at' => now(),
            ]);
            $this->synchronizePayrollPeriod(
                $request->user()->id,
                (int) $payroll->period_month,
                (int) $payroll->period_year,
                $policy,
                outletIds: $request->user()->role === User::ROLE_SUPERVISOR
                    ? $this->scheduleOutletIds($request->user())
                    : null,
            );
            $payroll = $query->firstOrFail();
        }
        $periodStart = Carbon::create((int) $payroll->period_year, (int) $payroll->period_month, 1)->toDateString();
        $periodEnd = Carbon::create((int) $payroll->period_year, (int) $payroll->period_month, 25)->toDateString();
        $activeWarnings = DB::table('warning_letters')->where('employee_id', $payroll->employee_id)
            ->where('status', 'issued')
            ->whereDate('issued_at', '<=', $periodEnd)
            ->whereDate('expires_at', '>=', $periodStart)
            ->get(['level']);
        $warningDeduction = $activeWarnings->contains('level', 2) ? 200_000 : 0;
        $bonusHeld = $activeWarnings->isNotEmpty();
        $overtimePay = $overtimeManual
            ? $overtimeShiftPay + (int) round($overtimeMinutes * (int) $validated['daily_salary'] / 480)
            : $this->payrollOvertimePay($payroll, (int) $validated['daily_salary']);
        $gross = ((int) $validated['work_days'] * (int) $validated['daily_salary'])
            + $overtimePay
            + ($bonusHeld ? 0 : (int) $validated['bonus']);
        $deductions = (int) $validated['finger_deduction'] + (int) $validated['late_deduction']
            + (int) $validated['material_deduction'] + (int) $validated['cash_advance']
            + $warningDeduction;
        DB::table('payrolls')->where('id', $payroll->id)->update([
            'work_days' => $validated['work_days'],
            'daily_salary' => $validated['daily_salary'],
            'bonus' => $validated['bonus'],
            'bonus_manual' => true,
            'finger_violations' => $validated['finger_violations'],
            'finger_deduction' => $validated['finger_deduction'],
            'late_count' => $validated['late_count'],
            'late_deduction' => $validated['late_deduction'],
            'material_deduction' => $validated['material_deduction'],
            'cash_advance' => $validated['cash_advance'],
            'warning_deduction' => $warningDeduction,
            'overtime_manual' => $overtimeManual,
            ...($overtimeManual ? [
                'overtime_shifts' => $overtimeShifts,
                'overtime_shift_rate' => $overtimeShiftRate,
                'overtime_shift_pay' => $overtimeShiftPay,
                'overtime_hours' => $overtimeHours,
                'overtime_minutes' => $overtimeMinutes,
            ] : []),
            'gross_total' => $gross,
            'deduction_total' => $deductions,
            'net_total' => max(0, $gross - $deductions),
            'notes' => $validated['notes'] ?? null,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Komponen payroll diperbarui.');
    }

    private function createAutomaticWarningSuggestions(array $employeeIds, int $month, int $year, AttendancePolicyService $policy): void
    {
        $periodEnd = Carbon::create($year, $month, 25)->toDateString();
        $attendanceEnd = Carbon::parse($periodEnd)->greaterThan(today())
            ? today()->toDateString()
            : $periodEnd;
        foreach ($employeeIds as $employeeId) {
            $logs = DB::table('attendance_logs')->where('employee_id', $employeeId)
                ->whereBetween('work_date', [Carbon::create($year, $month, 1)->toDateString(), $attendanceEnd])->get();
            $late = $logs->where('exception_confirmed', false)->pluck('late_minutes')->map(fn ($minutes) => (int) $minutes)->all();
            $finger = $logs->where('absence_status', 'forgot_finger')->count();
            $scheduledDates = DB::table('staff_schedules')->where('employee_id', $employeeId)
                ->whereBetween('work_date', [Carbon::create($year, $month, 1)->toDateString(), $attendanceEnd])
                ->where('approval_status', 'approved')
                ->whereNotIn('shift_code', ['OFF', 'IZIN', 'CUTI'])->pluck('work_date');
            $loggedDates = $logs->pluck('work_date');
            $result = $policy->evaluateMonth($late, $finger, $scheduledDates->diff($loggedDates)->isNotEmpty());
            $issuedWarnings = DB::table('warning_letters')->where('employee_id', $employeeId)
                ->where('status', 'issued')
                ->orderByDesc('level')
                ->get(['level', 'issued_at']);
            $highestIssuedLevel = (int) ($issuedWarnings->max('level') ?? 0);
            $nextLevel = $highestIssuedLevel + 1;
            $automaticLevel = null;
            $reasonType = 'attendance';
            $reason = null;

            if ($highestIssuedLevel === 0 && $result['warning']) {
                $automaticLevel = 1;
                $reason = "SP1 otomatis berdasarkan pelanggaran presensi SOP periode {$month}/{$year}.";
            } elseif ($highestIssuedLevel === 1) {
                $sp1 = $issuedWarnings->firstWhere('level', 1);
                $sp1IssuedAt = $sp1 ? Carbon::parse($sp1->issued_at) : null;
                $repeatedLates = $sp1IssuedAt
                    ? $logs->filter(fn ($log) => ! $log->exception_confirmed
                        && (int) $log->late_minutes > 0
                        && Carbon::parse($log->work_date)->greaterThan($sp1IssuedAt))->count()
                    : 0;
                if ($sp1IssuedAt
                    && $sp1IssuedAt->copy()->addMonthNoOverflow()->subDay()->greaterThanOrEqualTo(Carbon::create($year, $month, 1))
                    && ($repeatedLates >= 3 || $result['warning'] === 2)) {
                    $automaticLevel = 2;
                    $reasonType = 'repeated_violation';
                    $reason = "SP2 otomatis: pelanggaran keterlambatan diulangi {$repeatedLates} kali setelah SP1 pada periode {$month}/{$year}.";
                }
            }

            if ($automaticLevel === null || $nextLevel !== $automaticLevel || $highestIssuedLevel >= 2) {
                continue;
            }
            $alreadyIssuedThisPeriod = DB::table('warning_letters')->where('employee_id', $employeeId)
                ->where('level', $automaticLevel)
                ->whereIn('status', ['issued', 'pending'])
                ->whereBetween('issued_at', [
                    Carbon::create($year, $month, 1)->toDateString(),
                    Carbon::create($year, $month, 1)->endOfMonth()->toDateString(),
                ])
                ->exists();
            if ($alreadyIssuedThisPeriod) {
                continue;
            }

            $issuedAt = Carbon::parse($logs->max('work_date') ?? Carbon::create($year, $month, 1)->toDateString());
            DB::table('warning_letters')->insert([
                'id' => (string) Str::uuid(),
                'employee_id' => $employeeId,
                'level' => $automaticLevel,
                'reason_type' => $reasonType,
                'source' => 'attendance',
                'reason' => $reason,
                'issued_at' => $issuedAt->toDateString(),
                'expires_at' => $automaticLevel === 3
                    ? $issuedAt->toDateString()
                    : $issuedAt->copy()->addMonthNoOverflow()->subDay()->toDateString(),
                'status' => 'issued',
                'issued_by' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function nextWarningLevel(string $employeeId, bool $lock = false, bool $includePending = false): ?int
    {
        $query = DB::table('warning_letters')
            ->where('employee_id', $employeeId)
            ->whereIn('status', $includePending ? ['issued', 'pending'] : ['issued'])
            ->orderByDesc('level');
        if ($lock) {
            $query->lockForUpdate();
        }
        $highestLevel = (int) ($query->value('level') ?? 0);

        return $highestLevel >= 3 ? null : $highestLevel + 1;
    }

    private function assertWarningPeriodsUnlocked(string $employeeId, array $ranges): void
    {
        $periods = collect($ranges)->flatMap(function (array $range) {
            $periods = [];
            $rangeStart = Carbon::parse($range[0]);
            $rangeEnd = Carbon::parse($range[1]);
            $period = $rangeStart->copy()->startOfMonth();
            $lastPeriod = $rangeEnd->copy()->startOfMonth();
            while ($period->lte($lastPeriod)) {
                $periodStart = $period->copy()->startOfMonth();
                $periodEnd = $period->copy()->day(25);
                if ($rangeStart->lte($periodEnd) && $rangeEnd->gte($periodStart)) {
                    $periods[] = [$period->month, $period->year];
                }
                $period->addMonth();
            }

            return $periods;
        })->unique(fn (array $period) => $period[0].'-'.$period[1]);
        foreach ($periods as [$month, $year]) {
            $lockedPayroll = DB::table('payrolls')
                ->where('employee_id', $employeeId)
                ->where('period_month', $month)
                ->where('period_year', $year)
                ->whereIn('status', ['approved', 'paid'])
                ->lockForUpdate()
                ->exists();
            $this->rejectOperationIf($lockedPayroll, 'SP tidak dapat diubah karena periode payroll terkait sudah disetujui atau dibayar.');
        }
    }

    private function terminateEmployeeForSp3(Employee $employee, Carbon $issuedAt): void
    {
        $employee->loadMissing('user');
        $employee->update([
            'employment_status' => Employee::STATUS_RESIGNED,
            'resigned_at' => $issuedAt->toDateString(),
        ]);
        $employee->user?->update([
            'role' => User::ROLE_USER,
            'is_active' => false,
        ]);
    }

    private function resynchronizeDraftPayrollsForEmployee(
        string $employeeId,
        string $userId,
        AttendancePolicyService $policy,
        ?array $outletIds = null,
    ): void {
        $draftPayrolls = DB::table('payrolls')->where('employee_id', $employeeId)
            ->where('status', 'draft')
            ->get(['period_month', 'period_year']);
        foreach ($draftPayrolls as $payroll) {
            $this->synchronizePayrollPeriod(
                $userId,
                (int) $payroll->period_month,
                (int) $payroll->period_year,
                $policy,
                outletIds: $outletIds,
            );
        }
    }

    private function assertLeaderRecordScope(User $user, string $outletId, string $divisionId): void
    {
        if ($user->role !== User::ROLE_LEADER) {
            return;
        }
        $profile = $this->leaderProfile($user);
        abort_unless($profile->outlet_id === $outletId && $profile->division_id === $divisionId, 403);
    }

    private function authorizeModule(Request $request, string $module): void
    {
        abort_unless(isset(self::MODULE_ROLES[$module]), 404);
        abort_unless($request->user()->hasRole(...self::MODULE_ROLES[$module]), 403);
        if (in_array($module, ['employees', 'schedules', 'maintenance', 'briefings'], true)
            && $request->user()->role === User::ROLE_LEADER) {
            $this->leaderProfile($request->user());
        }
    }

    private function rejectOperationIf(bool $condition, string $message): void
    {
        if ($condition) {
            throw ValidationException::withMessages(['operation' => $message]);
        }
    }

    private function employeesFor(User $user): Builder
    {
        $query = Employee::query();
        if ($user->role === User::ROLE_LEADER) {
            $profile = $this->leaderProfile($user);
            $query->where('outlet_id', $profile->outlet_id)->where('division_id', $profile->division_id);
        } elseif ($user->role === User::ROLE_SUPERVISOR) {
            $query->whereIn('outlet_id', $this->scheduleOutletIds($user))
                ->where(function ($query) {
                    $query->whereIn('position', ['crew', 'leader'])
                        ->orWhereNull('position')
                        ->orWhere('position', 'like', 'Leader %');
                })
                ->where(function ($query) {
                    $query->whereNull('position')
                        ->orWhereNotIn('position', ['spv', 'manager', 'purchasing', 'roastery']);
                })
                ->whereDoesntHave('user', fn ($query) => $query->whereIn('role', [
                    User::ROLE_SUPERVISOR,
                    User::ROLE_MANAGER,
                    User::ROLE_ADMIN,
                ]));
        } elseif ($user->role === User::ROLE_USER) {
            $query->whereKey($user->employee?->id ?? '');
        }

        return $query;
    }

    private function leaderProfile(User $user): Employee
    {
        $profile = $user->employee;
        abort_unless($profile, 403, 'Akun Leader belum ditautkan ke data karyawan, outlet, dan divisi.');

        return $profile;
    }

    private function normalizeEmployeeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    }

    private function resolveAttendanceEmployee(Collection $employees, string $identifier, string $employeeName): ?Employee
    {
        $normalizedIdentifier = $this->normalizeEmployeeIdentifier($identifier);
        $idMatches = $employees->filter(fn (Employee $employee) => (
            ($employee->fingerprint_id !== null
                && $this->normalizeEmployeeIdentifier((string) $employee->fingerprint_id) === $normalizedIdentifier)
            || ($employee->employee_number !== null
                && $this->normalizeEmployeeIdentifier((string) $employee->employee_number) === $normalizedIdentifier)
        ));
        $normalizedName = $this->normalizeAttendanceName($employeeName, $identifier);
        $nameMatches = $normalizedName === ''
            ? collect()
            : $employees->filter(fn (Employee $employee) => $this->normalizeAttendanceName($employee->full_name, $identifier) === $normalizedName);

        if ($idMatches->count() === 1) {
            return $idMatches->first();
        }
        if (
            $idMatches->count() > 1
            && $nameMatches->count() === 1
            && $idMatches->contains('id', $nameMatches->first()->id)
        ) {
            return $nameMatches->first();
        }
        if ($idMatches->isEmpty() && $nameMatches->count() === 1) {
            return $nameMatches->first();
        }

        return null;
    }

    private function normalizeAttendanceName(string $name, ?string $identifier = null): string
    {
        $normalized = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}]+/u', '', $name)));

        if ($identifier !== null
            && $this->normalizeEmployeeIdentifier($identifier) === '11'
            && $normalized === 'zilong') {
            return 'zein';
        }

        return $normalized;
    }

    private function normalizeEmployeeIdentifier(string $identifier): string
    {
        $identifier = trim($identifier);

        return ctype_digit($identifier)
            ? ltrim($identifier, '0') ?: '0'
            : mb_strtolower($identifier);
    }

    private function shiftStart(?string $shiftCode, ?string $outletId): ?string
    {
        return match ($shiftCode) {
            '1' => '06:30',
            '2' => $outletId && Outlet::whereKey($outletId)->value('code') === 'MAD_BAKER' ? '13:00' : '14:00',
            'MIDDLE' => '10:00',
            default => null,
        };
    }

    private function shiftEnd(?string $shiftCode, ?string $outletCode): ?string
    {
        return match ($shiftCode) {
            '1' => '14:30',
            '2' => $outletCode === 'MAD_BAKER' ? '21:00' : '22:00',
            'MIDDLE' => '18:00',
            default => null,
        };
    }

    private function resolveWorkedShiftCode(
        ?string $scheduledShiftCode,
        ?string $verifiedShiftCode,
        Collection $times,
        Employee $employee,
    ): ?string {
        if ($verifiedShiftCode !== null) {
            return $verifiedShiftCode;
        }
        if ($times->count() < 2) {
            return null;
        }

        $firstPunch = substr((string) $times->first(), 0, 5);
        $lastPunch = substr((string) $times->last(), 0, 5);
        $scheduledStart = $this->shiftStart($scheduledShiftCode, $employee->outlet_id);
        if ($scheduledStart !== null
            && abs($this->timeInMinutes($scheduledStart) - $this->timeInMinutes($firstPunch)) <= 60) {
            return $scheduledShiftCode;
        }
        if (! in_array($scheduledShiftCode, ['1', '2', 'MIDDLE', 'OFF', 'IZIN', 'CUTI'], true)) {
            return null;
        }

        $inferredShiftCode = $this->inferShiftCodeFromPunches($firstPunch, $lastPunch, $employee);
        if ($inferredShiftCode !== null) {
            return $inferredShiftCode;
        }

        return null;
    }

    private function minutesAfterShiftStart(string $workDate, string $shiftStart, string $firstPunch): int
    {
        $scheduledStart = Carbon::parse($workDate.' '.$shiftStart);
        $clockIn = Carbon::parse($workDate.' '.substr($firstPunch, 0, 8));

        return $clockIn->greaterThan($scheduledStart)
            ? (int) $scheduledStart->diffInMinutes($clockIn)
            : 0;
    }

    private function keyholderPunchForDate(string $outletId, string $workDate, object $rule): ?string
    {
        if ($rule->manual_punch_time) {
            return substr((string) $rule->manual_punch_time, 0, 8);
        }

        return $this->clauPunchForOutlet($outletId, $workDate);
    }

    private function recalculateKeyholderToleranceForDate(
        string $outletId,
        string $workDate,
        User $updatedBy,
        AttendancePolicyService $policy,
    ): void {
        $rule = DB::table('attendance_keyholder_tolerances')
            ->where('outlet_id', $outletId)
            ->where('work_date', $workDate)
            ->first();
        $keyholderPunch = $rule
            ? $this->keyholderPunchForDate($outletId, $workDate, $rule)
            : null;
        $keyholderIsLate = $keyholderPunch !== null
            && $this->minutesAfterShiftStart($workDate, '06:30', $keyholderPunch) > 0;

        $logs = DB::table('attendance_logs')
            ->join('employees', 'employees.id', '=', 'attendance_logs.employee_id')
            ->leftJoin('staff_schedules', function ($join) {
                $join->on('staff_schedules.employee_id', '=', 'attendance_logs.employee_id')
                    ->on('staff_schedules.work_date', '=', 'attendance_logs.work_date')
                    ->where('staff_schedules.approval_status', 'approved');
            })
            ->where('employees.outlet_id', $outletId)
            ->where('attendance_logs.work_date', $workDate)
            ->get([
                'attendance_logs.*',
                'employees.outlet_id',
                'staff_schedules.shift_code as scheduled_shift_code',
            ]);

        foreach ($logs as $log) {
            if ($log->exception_confirmed && $log->exception_type !== 'keyholder_delay') {
                continue;
            }
            $times = collect(json_decode($log->punches, true, flags: JSON_THROW_ON_ERROR))
                ->map(fn ($time) => substr((string) $time, 0, 8))
                ->filter()
                ->sort()
                ->values();
            $employee = Employee::find($log->employee_id);
            if (! $employee) {
                continue;
            }
            $workedShiftCode = $this->resolveWorkedShiftCode(
                $log->scheduled_shift_code,
                $log->verified_shift_code,
                $times,
                $employee,
            );
            $applies = $rule !== null && $keyholderIsLate && $workedShiftCode === '1' && $times->isNotEmpty();
            if (! $applies && $log->exception_type !== 'keyholder_delay') {
                continue;
            }

            $start = $this->shiftStart($workedShiftCode, $outletId);
            if (! $start || $times->isEmpty()) {
                continue;
            }
            $lateMinutes = $applies
                ? $policy->keyholderLateMinutes($times->first())
                : $this->minutesAfterShiftStart($workDate, $start, $times->first());
            if ($applies && $rule->manual_punch_time !== null) {
                $lateMinutes = 0;
            }
            DB::table('attendance_logs')->where('id', $log->id)->update([
                'late_minutes' => $lateMinutes,
                'exception_type' => $applies ? 'keyholder_delay' : null,
                'exception_confirmed' => $applies && $lateMinutes === 0,
                'exception_confirmed_by' => null,
                'exception_evidence_path' => null,
                'warning_suggestion' => $lateMinutes > 30 ? 'SP1' : null,
                'updated_at' => now(),
            ]);
            $this->resynchronizeDraftPayrollsForEmployee($employee->id, $updatedBy->id, $policy);
        }
    }

    private function isAufa(Employee $employee): bool
    {
        $name = $this->normalizeEmployeeName($employee->full_name);

        return $name === 'aufa'
            || ($employee->position === 'spv' && str_starts_with($name, 'aufa '));
    }

    private function isClau(Employee $employee): bool
    {
        return mb_strtolower(trim($employee->full_name)) === 'clau'
            || str_starts_with(mb_strtolower(trim($employee->full_name)), 'clau ');
    }

    private function isAufaAccount(User $user): bool
    {
        $accountName = $this->normalizeEmployeeName($user->name);

        return $accountName === 'aufa'
            || str_starts_with($accountName, 'aufa ')
            || ($user->employee !== null && $this->isAufa($user->employee));
    }

    private function openingClauPunch(Employee $employee, string $workDate): ?string
    {
        return $this->clauPunchForOutlet($employee->outlet_id, $workDate);
    }

    private function clauPunchForOutlet(string $outletId, string $workDate): ?string
    {
        $clauEmployees = Employee::query()
            ->where('outlet_id', $outletId)
            ->whereRaw('(LOWER(TRIM(full_name)) = ? OR LOWER(TRIM(full_name)) LIKE ?)', ['clau', 'clau %'])
            ->limit(2)
            ->get(['id']);
        if ($clauEmployees->count() !== 1) {
            return null;
        }

        $log = DB::table('attendance_logs')
            ->where('employee_id', $clauEmployees->first()->id)
            ->where('work_date', $workDate)
            ->first(['punches']);
        if (! $log) {
            return null;
        }

        $times = collect(json_decode($log->punches, true, flags: JSON_THROW_ON_ERROR))
            ->map(fn ($time) => substr((string) $time, 0, 8))
            ->filter()
            ->sort()
            ->values();

        return $times->first();
    }

    private function lateMinutesAfterOpeningGrace(
        string $workDate,
        string $shiftStart,
        string $firstPunch,
        string $clauPunch,
    ): int {
        $scheduledStart = Carbon::parse($workDate.' '.$shiftStart);
        $toleratedUntil = Carbon::parse($workDate.' '.substr($clauPunch, 0, 8))->addMinutes(10);
        if ($toleratedUntil->lessThan($scheduledStart)) {
            $toleratedUntil = $scheduledStart;
        }
        $clockIn = Carbon::parse($workDate.' '.substr($firstPunch, 0, 8));

        return $clockIn->greaterThan($toleratedUntil)
            ? (int) $toleratedUntil->diffInMinutes($clockIn)
            : 0;
    }

    private function payrollOvertimePay(object $payroll, int $dailySalary): int
    {
        $overtimeMinutes = (int) ($payroll->overtime_minutes ?? 0);
        $shiftOvertimePay = (int) ($payroll->overtime_shift_pay ?? 0);
        if ($shiftOvertimePay === 0) {
            $shiftOvertimePay = (int) $payroll->overtime_shifts * (int) $payroll->overtime_shift_rate;
        }
        $hourlyOvertime = $overtimeMinutes > 0
            ? (int) round($overtimeMinutes * $dailySalary / 480)
            : (int) round((float) $payroll->overtime_hours * floor($dailySalary / 8));

        return $shiftOvertimePay + $hourlyOvertime;
    }

    private function timeInMinutes(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $hours * 60 + $minutes;
    }

    private function inferShiftCodeFromPunches(string $firstPunch, string $lastPunch, Employee $employee): ?string
    {
        $matches = collect(['1', '2', 'MIDDLE'])->map(function ($shiftCode) use (
            $firstPunch,
            $lastPunch,
            $employee,
        ) {
            $start = $this->shiftStart($shiftCode, $employee->outlet_id);
            $end = $this->shiftEnd($shiftCode, $employee->outlet?->code);
            if (! $start || ! $end
                || abs($this->timeInMinutes($start) - $this->timeInMinutes($firstPunch)) > 60
                || $this->timeInMinutes($lastPunch) < $this->timeInMinutes($end) - 30) {
                return null;
            }

            return [
                'code' => $shiftCode,
                'start_difference' => abs($this->timeInMinutes($start) - $this->timeInMinutes($firstPunch)),
            ];
        })->filter()->sortBy('start_difference')->values();

        if ($matches->isEmpty()
            || ($matches->count() > 1 && $matches[0]['start_difference'] === $matches[1]['start_difference'])) {
            return null;
        }

        return $matches[0]['code'];
    }

    private function moduleTitle(string $module): string
    {
        return [
            'employees' => 'Kelola Tim & Anggota Divisi',
            'staff-shifts' => 'Jadwal Shift Staf Semua Outlet',
            'schedules' => 'Jadwal Shift Divisi',
            'leave' => 'Pengajuan Izin / Libur',
            'maintenance' => 'Form Maintenance',
            'briefings' => 'List Point Briefing',
            'spv-schedule' => 'Schedule & Daily Activity SPV/Manager',
            'spv-assignments' => 'Kelola Akun SPV & Outlet',
            'attendance' => 'Import & Rekap Presensi Fingerprint',
            'approvals' => 'Approval Laporan Leader',
            'warnings' => 'Manajemen SP & Evaluasi KPI',
            'payroll' => 'Generator Slip Gaji (Payroll)',
            'payroll-bonuses' => 'Atur Bonus Karyawan',
        ][$module];
    }

    private function monthNames(): array
    {
        return [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    }
}
