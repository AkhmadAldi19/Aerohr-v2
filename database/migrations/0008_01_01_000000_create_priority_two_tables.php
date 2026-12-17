<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'bank_name')) {
                $table->string('bank_name', 60)->nullable()->after('base_salary');
            }
            if (! Schema::hasColumn('users', 'bank_account')) {
                $table->string('bank_account', 60)->nullable()->after('bank_name');
            }
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('payroll_items', 'bonus_pay')) {
                $table->unsignedBigInteger('bonus_pay')->default(0)->after('reimbursement_pay');
            }
            if (! Schema::hasColumn('payroll_items', 'other_deduction')) {
                $table->unsignedBigInteger('other_deduction')->default(0)->after('tax_deduction');
            }
        });

        Schema::create('announcements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->text('body');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();
        });

        Schema::create('division_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('division_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('users')->cascadeOnDelete();
            $table->string('period_label', 80);
            $table->string('title', 160);
            $table->text('summary');
            $table->string('blockers', 255)->nullable();
            $table->string('hiring_need', 255)->nullable();
            $table->string('status', 32)->default('Terkirim'); // Terkirim | Diterima | Perlu Tindak Lanjut
            $table->string('reviewer_note', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('saas_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('invoice_number', 50)->unique();
            $table->string('plan_slug', 40);
            $table->string('billing_period', 40);
            $table->unsignedBigInteger('amount');
            $table->string('status', 32)->default('Belum Bayar'); // Belum Bayar | Menunggu Verifikasi | Lunas
            $table->string('payment_note', 255)->nullable();
            $table->date('due_date');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_invoices');
        Schema::dropIfExists('division_reports');
        Schema::dropIfExists('division_messages');
        Schema::dropIfExists('announcements');

        Schema::table('payroll_items', function (Blueprint $table): void {
            if (Schema::hasColumn('payroll_items', 'other_deduction')) {
                $table->dropColumn('other_deduction');
            }
            if (Schema::hasColumn('payroll_items', 'bonus_pay')) {
                $table->dropColumn('bonus_pay');
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'bank_account')) {
                $table->dropColumn('bank_account');
            }
            if (Schema::hasColumn('users', 'bank_name')) {
                $table->dropColumn('bank_name');
            }
        });
    }
};
