<?php

namespace Tests\Feature;

use App\Mail\HrWorkflowNotificationMail;
use App\Models\Division;
use App\Models\Employee;
use App\Models\Outlet;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class HrWorkflowNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_submission_emails_assigned_supervisor_and_decision_emails_leader(): void
    {
        Mail::fake();
        [$outlet, $division, $leader, $supervisor] = $this->createLeaderAndSupervisor();
        $staff = Employee::create([
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Scheduled Crew',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        $workDate = now()->addDays(3);
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $staff->id,
            'work_date' => $workDate->toDateString(),
            'shift_code' => '1',
            'warehouse_duty' => false,
            'approval_status' => 'draft',
            'created_by' => $leader->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($leader)
            ->post(route('hr.operations.store', ['module' => 'schedules']), [
                'schedule_action' => 'submit-month',
                'month' => $workDate->month,
                'year' => $workDate->year,
            ])
            ->assertSessionHasNoErrors();

        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Pengajuan jadwal menunggu persetujuan'
            && $mail->hasTo($supervisor->email)
            && str_contains($mail->render(), 'Email Workflow Outlet')
        );

        $submission = DB::table('staff_schedule_submissions')->firstOrFail();
        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', [
                'module' => 'approvals',
                'id' => $submission->id,
            ]), [
                'type' => 'staff_schedule_submissions',
                'action' => 'approve',
            ])
            ->assertSessionHasNoErrors();

        Mail::assertSent(HrWorkflowNotificationMail::class, 2);
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Jadwal disetujui'
            && $mail->hasTo($leader->email)
        );
    }

    public function test_maintenance_report_and_approval_emails_are_sent_to_the_related_roles(): void
    {
        Mail::fake();
        [$outlet, $division, $leader, $supervisor] = $this->createLeaderAndSupervisor();

        $this->actingAs($leader)
            ->post(route('hr.operations.store', ['module' => 'maintenance']), [
                'item_name' => 'Mesin kopi',
                'reported_at' => now()->toDateString(),
                'details' => 'Mesin mengeluarkan suara tidak normal.',
                'progress' => 'pending',
            ])
            ->assertSessionHasNoErrors();

        $form = DB::table('maintenance_forms')->where('item_name', 'Mesin kopi')->firstOrFail();
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Laporan maintenance baru menunggu persetujuan'
            && $mail->hasTo($supervisor->email)
        );

        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $form->id]), [
                'type' => 'maintenance_forms',
                'action' => 'reject',
                'decision_note' => 'Mohon lengkapi detail pemeriksaan.',
            ])
            ->assertSessionHasNoErrors();

        Mail::assertSent(HrWorkflowNotificationMail::class, 2);
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Laporan maintenance ditolak'
            && $mail->hasTo($leader->email)
        );
        $this->assertSame('rejected', DB::table('maintenance_forms')->where('id', $form->id)->value('approval_status'));
    }

    public function test_briefing_submission_and_decision_notify_supervisor_and_leader(): void
    {
        Mail::fake();
        [$outlet, $division, $leader, $supervisor] = $this->createLeaderAndSupervisor();

        $this->actingAs($leader)
            ->post(route('hr.operations.store', ['module' => 'briefings']), [
                'period_date' => now()->addDay()->toDateString(),
                'point_items' => ['Cek kebersihan bar', 'Pastikan stok bahan siap'],
            ])
            ->assertSessionHasNoErrors();

        $briefing = DB::table('briefing_points')->firstOrFail();
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Pengajuan briefing baru menunggu persetujuan'
            && $mail->hasTo($supervisor->email)
        );

        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $briefing->id]), [
                'type' => 'briefing_points',
                'action' => 'approve',
            ])
            ->assertSessionHasNoErrors();

        Mail::assertSent(HrWorkflowNotificationMail::class, 2);
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Briefing disetujui'
            && $mail->hasTo($leader->email)
        );
    }

    public function test_leave_request_and_decision_notify_supervisor_and_employee(): void
    {
        Mail::fake();
        [$outlet, $division, , $supervisor] = $this->createLeaderAndSupervisor();
        $employeeUser = User::factory()->create(['role' => User::ROLE_USER]);
        $employee = Employee::create([
            'user_id' => $employeeUser->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Leave Request Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        $requestedDate = now()->next(Carbon::MONDAY);

        $this->actingAs($employeeUser)
            ->post(route('hr.operations.store', ['module' => 'leave']), [
                'request_type' => 'off',
                'requested_date' => $requestedDate->toDateString(),
                'reason' => 'Keperluan keluarga.',
            ])
            ->assertSessionHasNoErrors();

        $leaveRequest = DB::table('leave_requests')->firstOrFail();
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Pengajuan izin menunggu persetujuan'
            && $mail->hasTo($supervisor->email)
        );

        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $leaveRequest->id]), [
                'type' => 'leave_requests',
                'action' => 'approve',
            ])
            ->assertSessionHasNoErrors();

        Mail::assertSent(HrWorkflowNotificationMail::class, 2);
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Pengajuan izin disetujui'
            && $mail->hasTo($employeeUser->email)
        );
        $this->assertSame($employee->id, $leaveRequest->employee_id);
    }

    public function test_attendance_exception_request_and_decision_notify_the_right_accounts(): void
    {
        Mail::fake();
        Storage::fake('public');
        [$outlet, $division, , $supervisor] = $this->createLeaderAndSupervisor();
        $employeeUser = User::factory()->create(['role' => User::ROLE_USER]);
        $employee = Employee::create([
            'user_id' => $employeeUser->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Exception Request Staff',
            'position' => 'crew',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 60_000,
        ]);
        $this->travelTo(now()->startOfDay()->addHours(6));
        $workDate = today()->toDateString();
        DB::table('staff_schedules')->insert([
            'id' => (string) Str::uuid(),
            'employee_id' => $employee->id,
            'work_date' => $workDate,
            'shift_code' => '1',
            'approval_status' => 'approved',
            'created_by' => $supervisor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($employeeUser)
            ->post(route('hr.operations.store', ['module' => 'leave']), [
                'request_type' => 'attendance_exception',
                'work_date' => $workDate,
                'exception_type' => 'disaster',
                'reason' => 'Kondisi darurat sebelum shift.',
                'evidence' => UploadedFile::fake()->image('evidence.jpg'),
            ])
            ->assertSessionHasNoErrors();

        $exception = DB::table('attendance_exceptions')->firstOrFail();
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Permohonan pengecualian presensi menunggu persetujuan'
            && $mail->hasTo($supervisor->email)
        );

        $this->actingAs($supervisor)
            ->post(route('hr.operations.action', ['module' => 'approvals', 'id' => $exception->id]), [
                'type' => 'attendance_exceptions',
                'action' => 'approve',
            ])
            ->assertSessionHasNoErrors();

        Mail::assertSent(HrWorkflowNotificationMail::class, 2);
        Mail::assertSent(HrWorkflowNotificationMail::class, fn (HrWorkflowNotificationMail $mail): bool => $mail->heading === 'Pengecualian presensi disetujui'
            && $mail->hasTo($employeeUser->email)
        );
    }

    private function createLeaderAndSupervisor(): array
    {
        $outlet = Outlet::create([
            'id' => (string) Str::uuid(),
            'name' => 'Email Workflow Outlet',
            'code' => 'EMAIL',
        ]);
        $division = Division::create([
            'code' => 'EMAIL',
            'name' => 'Email Workflow Division',
        ]);
        $leader = User::factory()->create(['role' => User::ROLE_LEADER]);
        Employee::create([
            'user_id' => $leader->id,
            'outlet_id' => $outlet->id,
            'division_id' => $division->id,
            'full_name' => 'Workflow Leader',
            'position' => 'leader',
            'employment_status' => Employee::STATUS_CONTRACT,
            'daily_base_salary' => 80_000,
        ]);
        $supervisor = User::factory()->create(['role' => User::ROLE_SUPERVISOR]);
        DB::table('spv_outlet_assignments')->insert([
            'user_id' => $supervisor->id,
            'outlet_id' => $outlet->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$outlet, $division, $leader, $supervisor];
    }
}
