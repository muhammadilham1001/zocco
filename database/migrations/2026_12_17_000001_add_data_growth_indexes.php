<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->index('reservation_date', 'reservations_date_index');
            $table->index(['outlet_id', 'reservation_date'], 'reservations_outlet_date_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'orders_user_created_index');
            $table->index(['status', 'paid_at'], 'orders_status_paid_index');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index(['order_id', 'product_type'], 'order_items_order_type_index');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->index(['employee_id', 'requested_date'], 'leave_employee_date_index');
            $table->index(['status', 'requested_date'], 'leave_status_date_index');
        });

        Schema::table('attendance_exceptions', function (Blueprint $table) {
            $table->index(['status', 'work_date'], 'attendance_exceptions_status_date_index');
        });

        Schema::table('maintenance_forms', function (Blueprint $table) {
            $table->index(['approval_status', 'reported_at'], 'maintenance_approval_reported_index');
        });

        Schema::table('briefing_points', function (Blueprint $table) {
            $table->index(['approval_status', 'period_date'], 'briefings_approval_period_index');
        });

        Schema::table('spv_schedules', function (Blueprint $table) {
            $table->index(['work_date', 'user_id'], 'spv_schedules_date_user_index');
        });

        Schema::table('warning_letters', function (Blueprint $table) {
            $table->index('issued_at', 'warning_letters_issued_at_index');
            $table->index(['employee_id', 'status', 'issued_at'], 'warning_employee_status_issued_index');
        });
    }

    public function down(): void
    {
        Schema::table('warning_letters', function (Blueprint $table) {
            $table->dropIndex('warning_letters_issued_at_index');
            $table->dropIndex('warning_employee_status_issued_index');
        });

        Schema::table('spv_schedules', function (Blueprint $table) {
            $table->dropIndex('spv_schedules_date_user_index');
        });

        Schema::table('briefing_points', function (Blueprint $table) {
            $table->dropIndex('briefings_approval_period_index');
        });

        Schema::table('maintenance_forms', function (Blueprint $table) {
            $table->dropIndex('maintenance_approval_reported_index');
        });

        Schema::table('attendance_exceptions', function (Blueprint $table) {
            $table->dropIndex('attendance_exceptions_status_date_index');
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropIndex('leave_employee_date_index');
            $table->dropIndex('leave_status_date_index');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_order_type_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_user_created_index');
            $table->dropIndex('orders_status_paid_index');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('reservations_date_index');
            $table->dropIndex('reservations_outlet_date_index');
        });
    }
};
