<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subscription_plans')) {
            Schema::create('subscription_plans', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('name', 100);
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->string('currency', 10)->default('IDR');
                $table->unsignedInteger('price_per_employee')->default(0);
                $table->unsignedInteger('minimum_monthly_charge')->default(0);
                $table->unsignedInteger('default_employee_quota')->default(100);
                $table->json('module_entitlements')->nullable();
                $table->json('feature_entitlements')->nullable();
                $table->json('pricing_metadata')->nullable();
                $table->date('effective_date')->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('platform_settings')) {
            Schema::create('platform_settings', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 80)->unique();
                $table->text('value')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('tenants')) {
            Schema::table('tenants', function (Blueprint $table): void {
                if (! Schema::hasColumn('tenants', 'legal_name')) {
                    $table->string('legal_name', 180)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'registration_number')) {
                    $table->string('registration_number', 80)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'tax_id')) {
                    $table->string('tax_id', 60)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'company_size')) {
                    $table->string('company_size', 40)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'address')) {
                    $table->text('address')->nullable();
                }
                if (! Schema::hasColumn('tenants', 'phone')) {
                    $table->string('phone', 40)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'website')) {
                    $table->string('website', 180)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'description')) {
                    $table->text('description')->nullable();
                }
                if (! Schema::hasColumn('tenants', 'timezone')) {
                    $table->string('timezone', 60)->default('Asia/Jakarta');
                }
                if (! Schema::hasColumn('tenants', 'default_locale')) {
                    $table->string('default_locale', 10)->default('id');
                }
                if (! Schema::hasColumn('tenants', 'currency')) {
                    $table->string('currency', 10)->default('IDR');
                }
                if (! Schema::hasColumn('tenants', 'date_format')) {
                    $table->string('date_format', 20)->default('d/m/Y');
                }
                if (! Schema::hasColumn('tenants', 'time_format')) {
                    $table->string('time_format', 20)->default('H:i');
                }
                if (! Schema::hasColumn('tenants', 'logo_path')) {
                    $table->string('logo_path', 255)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'display_name')) {
                    $table->string('display_name', 120)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'brand_primary_color')) {
                    $table->string('brand_primary_color', 20)->default('#0066FF');
                }
                if (! Schema::hasColumn('tenants', 'brand_accent_color')) {
                    $table->string('brand_accent_color', 20)->default('#FFA000');
                }
                if (! Schema::hasColumn('tenants', 'document_header_note')) {
                    $table->string('document_header_note', 255)->nullable();
                }
                if (! Schema::hasColumn('tenants', 'attendance_policy')) {
                    $table->json('attendance_policy')->nullable();
                }
                if (! Schema::hasColumn('tenants', 'enabled_modules')) {
                    $table->json('enabled_modules')->nullable();
                }
                if (! Schema::hasColumn('tenants', 'subscription_plan_id')) {
                    $table->unsignedBigInteger('subscription_plan_id')->nullable()->index();
                }
                if (! Schema::hasColumn('tenants', 'custom_employee_quota')) {
                    $table->unsignedInteger('custom_employee_quota')->nullable();
                }
            });
        }

        if (Schema::hasTable('departments')) {
            Schema::table('departments', function (Blueprint $table): void {
                if (! Schema::hasColumn('departments', 'parent_id')) {
                    $table->unsignedBigInteger('parent_id')->nullable()->index();
                }
                if (! Schema::hasColumn('departments', 'unit_type')) {
                    $table->string('unit_type', 30)->default('department');
                }
                if (! Schema::hasColumn('departments', 'manager_id')) {
                    $table->unsignedBigInteger('manager_id')->nullable()->index();
                }
                if (! Schema::hasColumn('departments', 'office_location_id')) {
                    $table->unsignedBigInteger('office_location_id')->nullable()->index();
                }
                if (! Schema::hasColumn('departments', 'is_active')) {
                    $table->boolean('is_active')->default(true);
                }
            });
        }

        if (Schema::hasTable('office_locations')) {
            Schema::table('office_locations', function (Blueprint $table): void {
                if (! Schema::hasColumn('office_locations', 'location_type')) {
                    $table->string('location_type', 30)->default('office');
                }
                if (! Schema::hasColumn('office_locations', 'code')) {
                    $table->string('code', 40)->nullable();
                }
            });
        }

        if (Schema::hasTable('work_shifts')) {
            Schema::table('work_shifts', function (Blueprint $table): void {
                if (! Schema::hasColumn('work_shifts', 'schedule_type')) {
                    $table->string('schedule_type', 30)->default('office');
                }
                if (! Schema::hasColumn('work_shifts', 'is_overnight')) {
                    $table->boolean('is_overnight')->default(false);
                }
                if (! Schema::hasColumn('work_shifts', 'break_minutes')) {
                    $table->unsignedSmallInteger('break_minutes')->default(60);
                }
                if (! Schema::hasColumn('work_shifts', 'early_leave_tolerance_minutes')) {
                    $table->unsignedSmallInteger('early_leave_tolerance_minutes')->default(15);
                }
                if (! Schema::hasColumn('work_shifts', 'working_days')) {
                    $table->json('working_days')->nullable();
                }
                if (! Schema::hasColumn('work_shifts', 'overtime_eligible')) {
                    $table->boolean('overtime_eligible')->default(true);
                }
                if (! Schema::hasColumn('work_shifts', 'effective_date')) {
                    $table->date('effective_date')->nullable();
                }
                if (! Schema::hasColumn('work_shifts', 'office_location_id')) {
                    $table->unsignedBigInteger('office_location_id')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('integration_configs')) {
            Schema::table('integration_configs', function (Blueprint $table): void {
                if (! Schema::hasColumn('integration_configs', 'rate_limit_per_minute')) {
                    $table->unsignedSmallInteger('rate_limit_per_minute')->nullable();
                }
            });
        }

        if (Schema::hasTable('leave_policies')) {
            Schema::table('leave_policies', function (Blueprint $table): void {
                if (! Schema::hasColumn('leave_policies', 'category')) {
                    $table->string('category', 40)->default('annual');
                }
                if (! Schema::hasColumn('leave_policies', 'is_paid')) {
                    $table->boolean('is_paid')->default(true);
                }
                if (! Schema::hasColumn('leave_policies', 'carry_forward_limit')) {
                    $table->unsignedSmallInteger('carry_forward_limit')->default(0);
                }
                if (! Schema::hasColumn('leave_policies', 'expiry_months')) {
                    $table->unsignedSmallInteger('expiry_months')->nullable();
                }
                if (! Schema::hasColumn('leave_policies', 'eligibility_months')) {
                    $table->unsignedSmallInteger('eligibility_months')->default(0);
                }
                if (! Schema::hasColumn('leave_policies', 'effective_date')) {
                    $table->date('effective_date')->nullable();
                }
            });
        }

        if (Schema::hasTable('company_holidays')) {
            Schema::table('company_holidays', function (Blueprint $table): void {
                if (! Schema::hasColumn('company_holidays', 'holiday_type')) {
                    $table->string('holiday_type', 30)->default('national');
                }
                if (! Schema::hasColumn('company_holidays', 'office_location_id')) {
                    $table->unsignedBigInteger('office_location_id')->nullable()->index();
                }
            });
        }

        if (Schema::hasTable('payroll_configs')) {
            Schema::table('payroll_configs', function (Blueprint $table): void {
                if (! Schema::hasColumn('payroll_configs', 'cutoff_day')) {
                    $table->unsignedTinyInteger('cutoff_day')->default(25);
                }
                if (! Schema::hasColumn('payroll_configs', 'payment_day')) {
                    $table->unsignedTinyInteger('payment_day')->default(28);
                }
                if (! Schema::hasColumn('payroll_configs', 'proration_mode')) {
                    $table->string('proration_mode', 30)->default('calendar_days');
                }
                if (! Schema::hasColumn('payroll_configs', 'rounding_unit')) {
                    $table->unsignedSmallInteger('rounding_unit')->default(100);
                }
                if (! Schema::hasColumn('payroll_configs', 'effective_date')) {
                    $table->date('effective_date')->nullable();
                }
                if (! Schema::hasColumn('payroll_configs', 'payslip_footer_note')) {
                    $table->string('payslip_footer_note', 255)->nullable();
                }
            });
        }

        if (Schema::hasTable('approval_authorities')) {
            Schema::table('approval_authorities', function (Blueprint $table): void {
                if (! Schema::hasColumn('approval_authorities', 'approver_type')) {
                    $table->string('approver_type', 30)->default('role');
                }
                if (! Schema::hasColumn('approval_authorities', 'approver_user_id')) {
                    $table->unsignedBigInteger('approver_user_id')->nullable()->index();
                }
                if (! Schema::hasColumn('approval_authorities', 'department_id')) {
                    $table->unsignedBigInteger('department_id')->nullable()->index();
                }
                if (! Schema::hasColumn('approval_authorities', 'allow_self_approval')) {
                    $table->boolean('allow_self_approval')->default(false);
                }
                if (! Schema::hasColumn('approval_authorities', 'workflow_version')) {
                    $table->unsignedInteger('workflow_version')->default(1);
                }
            });
        }

        // Idempotent initialization of default editable SaaS plan templates & platform rate bounds
        if (Schema::hasTable('subscription_plans')) {
            \App\Models\SubscriptionPlan::ensureDefaultTemplates();
        }
        if (Schema::hasTable('platform_settings')) {
            \App\Models\PlatformSetting::query()->firstOrCreate(
                ['key' => \App\Models\PlatformSetting::KEY_WEBHOOK_RATE_MIN],
                ['value' => (string) \App\Models\PlatformSetting::FALLBACK_WEBHOOK_MIN]
            );
            \App\Models\PlatformSetting::query()->firstOrCreate(
                ['key' => \App\Models\PlatformSetting::KEY_WEBHOOK_RATE_DEFAULT],
                ['value' => (string) \App\Models\PlatformSetting::FALLBACK_WEBHOOK_DEFAULT]
            );
            \App\Models\PlatformSetting::query()->firstOrCreate(
                ['key' => \App\Models\PlatformSetting::KEY_WEBHOOK_RATE_MAX],
                ['value' => (string) \App\Models\PlatformSetting::FALLBACK_WEBHOOK_MAX]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_settings');
        Schema::dropIfExists('subscription_plans');
    }
};
