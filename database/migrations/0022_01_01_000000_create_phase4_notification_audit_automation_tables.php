<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_notifications')) {
            Schema::table('app_notifications', function (Blueprint $table): void {
                if (! Schema::hasColumn('app_notifications', 'priority')) {
                    $table->string('priority', 20)->default('normal')->after('category');
                }
                if (! Schema::hasColumn('app_notifications', 'event_type')) {
                    $table->string('event_type', 100)->nullable()->after('priority');
                }
                if (! Schema::hasColumn('app_notifications', 'subject_type')) {
                    $table->string('subject_type', 100)->nullable()->after('event_type');
                }
                if (! Schema::hasColumn('app_notifications', 'subject_id')) {
                    $table->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
                }
                if (! Schema::hasColumn('app_notifications', 'dedup_key')) {
                    $table->string('dedup_key', 120)->nullable()->after('subject_id');
                }
                if (! Schema::hasColumn('app_notifications', 'correlation_id')) {
                    $table->string('correlation_id', 64)->nullable()->after('dedup_key');
                }
                if (! Schema::hasColumn('app_notifications', 'archived_at')) {
                    $table->timestamp('archived_at')->nullable()->after('read_at');
                }
                if (! Schema::hasColumn('app_notifications', 'meta')) {
                    $table->json('meta')->nullable()->after('archived_at');
                }
                $table->index(['user_id', 'read_at', 'archived_at'], 'idx_notifs_user_read_arch');
                $table->index(['tenant_id', 'dedup_key'], 'idx_notifs_tenant_dedup');
            });
        }

        if (Schema::hasTable('audit_logs')) {
            Schema::table('audit_logs', function (Blueprint $table): void {
                if (! Schema::hasColumn('audit_logs', 'log_channel')) {
                    $table->string('log_channel', 20)->default('audit')->after('action');
                }
                if (! Schema::hasColumn('audit_logs', 'correlation_id')) {
                    $table->string('correlation_id', 64)->nullable()->after('log_channel');
                }
                if (! Schema::hasColumn('audit_logs', 'outcome')) {
                    $table->string('outcome', 20)->default('success')->after('correlation_id');
                }
                if (! Schema::hasColumn('audit_logs', 'safe_changes')) {
                    $table->json('safe_changes')->nullable()->after('details');
                }
                $table->index(['tenant_id', 'log_channel', 'created_at'], 'idx_audit_tenant_channel_date');
            });
        }

        if (! Schema::hasTable('notification_preferences')) {
            Schema::create('notification_preferences', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->string('scope', 20)->default('user'); // user | tenant
                $table->boolean('in_app_enabled')->default(true);
                $table->boolean('email_enabled')->default(false);
                $table->string('digest_mode', 20)->default('immediate'); // immediate | daily_digest
                $table->string('quiet_hours_start', 5)->nullable(); // HH:MM
                $table->string('quiet_hours_end', 5)->nullable();   // HH:MM
                $table->string('timezone', 64)->nullable();
                $table->string('locale', 10)->nullable();
                $table->unsignedInteger('reminder_offset_minutes')->default(60);
                $table->json('category_preferences')->nullable();
                $table->timestamps();

                $table->unique(['tenant_id', 'user_id', 'scope'], 'uq_notif_pref_scope');
            });
        }

        if (! Schema::hasTable('notification_deliveries')) {
            Schema::create('notification_deliveries', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
                $table->foreignId('app_notification_id')->constrained('app_notifications')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('channel', 20); // in_app | email
                $table->string('status', 20)->default('pending'); // pending|queued|processing|accepted|failed|suppressed|cancelled
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->unsignedSmallInteger('max_attempts')->default(3);
                $table->string('correlation_id', 64)->nullable();
                $table->string('last_error', 255)->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'status', 'channel'], 'idx_deliveries_tenant_status');
                $table->index(['app_notification_id', 'channel'], 'idx_deliveries_notif_channel');
            });
        }

        if (! Schema::hasTable('reminder_rules')) {
            Schema::create('reminder_rules', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('payroll_group_id')->nullable()->constrained('payroll_groups')->nullOnDelete();
                $table->string('name', 120);
                $table->string('category', 40)->default('reminder');
                $table->string('priority', 20)->default('normal');
                $table->string('recurrence_type', 20)->default('monthly'); // once|daily|weekly|biweekly|semi_monthly|monthly
                $table->date('anchor_date');
                $table->date('end_date')->nullable();
                $table->string('run_time', 5)->default('09:00');
                $table->string('timezone', 64)->default('Asia/Jakarta');
                $table->unsignedTinyInteger('day_of_week')->nullable(); // 1=Mon..7=Sun
                $table->unsignedTinyInteger('day_of_month')->nullable(); // 1..31
                $table->unsignedTinyInteger('semi_monthly_second_day')->nullable(); // 16..31
                $table->string('short_month_policy', 20)->default('last_day'); // last_day | skip
                $table->string('weekend_adjustment', 30)->default('none'); // none|previous_working_day|next_working_day
                $table->string('holiday_adjustment', 30)->default('none'); // none|previous_working_day|next_working_day
                $table->string('misfire_policy', 20)->default('run_once'); // run_once | skip
                $table->string('action_type', 40)->default('in_app_notification'); // allowlisted safe actions only
                $table->string('target_permission', 80)->nullable();
                $table->string('title_template', 155);
                $table->text('message_template');
                $table->string('action_route', 100)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('next_run_at')->nullable();
                $table->timestamp('last_run_at')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'is_active', 'next_run_at'], 'idx_reminders_due');
            });
        }

        if (! Schema::hasTable('automation_executions')) {
            Schema::create('automation_executions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('reminder_rule_id')->constrained('reminder_rules')->cascadeOnDelete();
                $table->string('scheduled_for', 32); // deterministic ISO slot for strict idempotency
                $table->string('status', 20)->default('completed'); // completed|skipped|failed
                $table->unsignedInteger('recipients_notified')->default(0);
                $table->string('correlation_id', 64)->nullable();
                $table->string('summary', 255)->nullable();
                $table->timestamp('executed_at')->nullable();
                $table->timestamps();

                $table->unique(['reminder_rule_id', 'scheduled_for'], 'uq_automation_exec_slot');
                $table->index(['tenant_id', 'executed_at'], 'idx_automation_exec_tenant');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_executions');
        Schema::dropIfExists('reminder_rules');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_preferences');
    }
};
