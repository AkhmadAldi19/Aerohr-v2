<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payroll_groups')) {
            Schema::create('payroll_groups', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->string('code', 40);
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('is_default')->default(false);
                $table->string('payroll_frequency', 24)->default('monthly'); // weekly | biweekly | semi_monthly | monthly
                $table->string('salary_basis_policy', 24)->default('monthly'); // monthly | daily | hourly
                $table->date('cycle_anchor_date')->nullable();
                $table->string('cutoff_mode', 24)->default('calendar_month'); // calendar_month | cutoff_day
                $table->unsignedTinyInteger('cutoff_day')->default(31); // 1..31 clamped to month end
                $table->unsignedTinyInteger('semi_monthly_split_day')->default(15); // 1..27
                $table->string('payment_schedule_type', 40)->default('fixed_day'); // fixed_day | fixed_weekday | period_end | days_after_period_end | working_days_after_period_end
                $table->unsignedTinyInteger('payment_day_value')->default(28);
                $table->unsignedTinyInteger('payment_weekday')->nullable(); // 1=Mon..7=Sun
                $table->string('weekend_adjustment', 32)->default('previous_working_day'); // none | previous_working_day | next_working_day
                $table->string('holiday_adjustment', 32)->default('previous_working_day'); // none | previous_working_day | next_working_day
                $table->unsignedBigInteger('office_location_id')->nullable()->index();
                $table->string('proration_mode', 24)->default('calendar_days'); // none | calendar_days | working_days
                $table->unsignedSmallInteger('rounding_unit')->default(100);
                $table->date('effective_date')->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();

                $table->unique(['tenant_id', 'code']);
            });
        }

        if (! Schema::hasTable('payroll_group_assignments')) {
            Schema::create('payroll_group_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('payroll_group_id')->constrained('payroll_groups')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->date('effective_start_date');
                $table->date('effective_end_date')->nullable();
                $table->boolean('is_primary')->default(true);
                $table->unsignedBigInteger('assigned_by')->nullable();
                $table->string('notes', 255)->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'user_id', 'effective_start_date'], 'pga_tenant_user_start_idx');
            });
        }

        if (Schema::hasTable('payroll_configs')) {
            Schema::table('payroll_configs', function (Blueprint $table): void {
                if (! Schema::hasColumn('payroll_configs', 'cutoff_mode')) {
                    $table->string('cutoff_mode', 24)->default('calendar_month');
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'salary_basis')) {
                    $table->string('salary_basis', 16)->default('monthly'); // monthly | daily | hourly
                }
                if (! Schema::hasColumn('users', 'daily_rate')) {
                    $table->unsignedBigInteger('daily_rate')->nullable();
                }
                if (! Schema::hasColumn('users', 'hourly_rate')) {
                    $table->unsignedBigInteger('hourly_rate')->nullable();
                }
            });
        }

        if (Schema::hasTable('payroll_runs')) {
            Schema::table('payroll_runs', function (Blueprint $table): void {
                if (! Schema::hasColumn('payroll_runs', 'payroll_group_id')) {
                    $table->unsignedBigInteger('payroll_group_id')->nullable()->index();
                }
                if (! Schema::hasColumn('payroll_runs', 'payroll_frequency')) {
                    $table->string('payroll_frequency', 24)->default('monthly');
                }
                if (! Schema::hasColumn('payroll_runs', 'period_code')) {
                    $table->string('period_code', 40)->nullable()->index();
                }
                if (! Schema::hasColumn('payroll_runs', 'payment_date')) {
                    $table->date('payment_date')->nullable();
                }
            });
        }

        // Idempotent initialization: create compatible Default Monthly PayrollGroup for existing tenants
        if (Schema::hasTable('tenants') && Schema::hasTable('payroll_groups')) {
            $now = now();
            foreach (DB::table('tenants')->pluck('id') as $tenantId) {
                $exists = DB::table('payroll_groups')
                    ->where('tenant_id', $tenantId)
                    ->where('is_default', true)
                    ->exists();
                if (! $exists) {
                    DB::table('payroll_groups')->insert([
                        'tenant_id' => $tenantId,
                        'code' => 'default-monthly',
                        'name' => 'Default Monthly Payroll',
                        'description' => 'Grup payroll bulanan default untuk kompatibilitas seluruh karyawan existing.',
                        'is_active' => true,
                        'is_default' => true,
                        'payroll_frequency' => 'monthly',
                        'salary_basis_policy' => 'monthly',
                        'cutoff_mode' => 'calendar_month',
                        'cutoff_day' => 31,
                        'semi_monthly_split_day' => 15,
                        'payment_schedule_type' => 'fixed_day',
                        'payment_day_value' => 28,
                        'weekend_adjustment' => 'previous_working_day',
                        'holiday_adjustment' => 'previous_working_day',
                        'proration_mode' => 'calendar_days',
                        'rounding_unit' => 100,
                        'version' => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_group_assignments');
        Schema::dropIfExists('payroll_groups');
    }
};
