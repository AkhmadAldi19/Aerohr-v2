<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('allowance_rate_percent', 5, 2)->default(10.00);
            $table->unsignedSmallInteger('overtime_divisor_hours')->default(173);
            $table->decimal('overtime_multiplier', 4, 2)->default(1.50);
            $table->decimal('bpjs_rate_percent', 5, 2)->default(3.00);
            $table->decimal('tax_rate_percent', 5, 2)->default(5.00);
            $table->unsignedBigInteger('tax_threshold')->default(6000000);
            $table->unsignedInteger('late_penalty_per_day')->default(0);
            $table->unsignedInteger('unpaid_leave_deduction_per_day')->default(0);
            $table->text('formula_notes')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->foreignId('hr_validated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('hr_validated_at')->nullable()->after('hr_validated_by');
            $table->string('hr_validation_note', 255)->nullable()->after('hr_validated_at');
            $table->boolean('is_locked')->default(false)->after('status');
            $table->timestamp('locked_at')->nullable()->after('is_locked');
            $table->string('reopen_reason', 255)->nullable()->after('owner_note');
            $table->foreignId('reopened_by')->nullable()->after('reopen_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable()->after('reopened_by');
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attendance_days')->default(0)->after('allowance');
            $table->unsignedSmallInteger('late_days')->default(0)->after('attendance_days');
            $table->unsignedSmallInteger('leave_days')->default(0)->after('late_days');
            $table->string('adjustment_reason', 255)->nullable()->after('other_deduction');
            $table->string('transfer_status', 30)->default('Menunggu')->after('payment_status'); // Menunggu | Berhasil | Gagal
            $table->string('transfer_reference', 80)->nullable()->after('transfer_status');
            $table->string('transfer_failure_reason', 255)->nullable()->after('transfer_reference');
            $table->timestamp('transferred_at')->nullable()->after('transfer_failure_reason');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->dropColumn([
                'attendance_days', 'late_days', 'leave_days', 'adjustment_reason',
                'transfer_status', 'transfer_reference', 'transfer_failure_reason', 'transferred_at',
            ]);
        });

        Schema::table('payroll_runs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('hr_validated_by');
            $table->dropConstrainedForeignId('reopened_by');
            $table->dropColumn([
                'hr_validated_at', 'hr_validation_note', 'is_locked', 'locked_at',
                'reopen_reason', 'reopened_at',
            ]);
        });

        Schema::dropIfExists('payroll_configs');
    }
};
