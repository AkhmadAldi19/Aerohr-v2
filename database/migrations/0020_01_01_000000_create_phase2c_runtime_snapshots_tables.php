<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'join_date')) {
                    $table->date('join_date')->nullable();
                }
            });
        }

        if (Schema::hasTable('payroll_runs')) {
            Schema::table('payroll_runs', function (Blueprint $table): void {
                if (! Schema::hasColumn('payroll_runs', 'config_snapshot')) {
                    $table->json('config_snapshot')->nullable();
                }
                if (! Schema::hasColumn('payroll_runs', 'cutoff_start_date')) {
                    $table->date('cutoff_start_date')->nullable();
                }
                if (! Schema::hasColumn('payroll_runs', 'cutoff_end_date')) {
                    $table->date('cutoff_end_date')->nullable();
                }
            });
        }

        if (Schema::hasTable('leave_requests')) {
            Schema::table('leave_requests', function (Blueprint $table): void {
                if (! Schema::hasColumn('leave_requests', 'workflow_version')) {
                    $table->unsignedInteger('workflow_version')->nullable();
                }
                if (! Schema::hasColumn('leave_requests', 'workflow_snapshot')) {
                    $table->json('workflow_snapshot')->nullable();
                }
                if (! Schema::hasColumn('leave_requests', 'is_paid')) {
                    // Nullable so legacy rows are not silently reclassified without verified history
                    $table->boolean('is_paid')->nullable();
                }
                if (! Schema::hasColumn('leave_requests', 'balance_deducted')) {
                    // Nullable so legacy approved leaves are not assumed un-deducted or double-deducted
                    $table->boolean('balance_deducted')->nullable();
                }
            });
        }

        if (Schema::hasTable('overtime_requests')) {
            Schema::table('overtime_requests', function (Blueprint $table): void {
                if (! Schema::hasColumn('overtime_requests', 'workflow_version')) {
                    $table->unsignedInteger('workflow_version')->nullable();
                }
                if (! Schema::hasColumn('overtime_requests', 'workflow_snapshot')) {
                    $table->json('workflow_snapshot')->nullable();
                }
            });
        }

        if (Schema::hasTable('claim_requests')) {
            Schema::table('claim_requests', function (Blueprint $table): void {
                if (! Schema::hasColumn('claim_requests', 'workflow_version')) {
                    $table->unsignedInteger('workflow_version')->nullable();
                }
                if (! Schema::hasColumn('claim_requests', 'workflow_snapshot')) {
                    $table->json('workflow_snapshot')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Additive columns retained on SQLite rollback to prevent destructive table rebuilds.
    }
};
