<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Additive composite performance indexes for high-frequency tenant/date/status queries (Checkpoint 7.6).
     * Rehearsed on isolated databases only during Phase 7 — never auto-applied to active DB without authorization.
     */
    public function up(): void
    {
        if (Schema::hasTable('attendance_logs')) {
            Schema::table('attendance_logs', function (Blueprint $table): void {
                $table->index(['tenant_id', 'attendance_date'], 'p7_att_tenant_date_idx');
            });
        }

        if (Schema::hasTable('leave_requests')) {
            Schema::table('leave_requests', function (Blueprint $table): void {
                $table->index(['tenant_id', 'status'], 'p7_leave_tenant_status_idx');
            });
        }

        if (Schema::hasTable('project_tasks')) {
            Schema::table('project_tasks', function (Blueprint $table): void {
                $table->index(['tenant_id', 'status', 'due_date'], 'p7_tasks_tenant_status_due_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendance_logs')) {
            Schema::table('attendance_logs', function (Blueprint $table): void {
                $table->dropIndex('p7_att_tenant_date_idx');
            });
        }
        if (Schema::hasTable('leave_requests')) {
            Schema::table('leave_requests', function (Blueprint $table): void {
                $table->dropIndex('p7_leave_tenant_status_idx');
            });
        }
        if (Schema::hasTable('project_tasks')) {
            Schema::table('project_tasks', function (Blueprint $table): void {
                $table->dropIndex('p7_tasks_tenant_status_due_idx');
            });
        }
    }
};
