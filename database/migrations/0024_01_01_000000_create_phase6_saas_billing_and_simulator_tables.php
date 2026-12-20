<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_plan_id')->constrained('subscription_plans')->cascadeOnDelete();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->unsignedInteger('version_number')->default(1);
            $table->string('status', 20)->default('draft'); // draft, scheduled, published, retired
            $table->string('pricing_model', 35)->default('per_employee');
            $table->string('currency', 10)->default('IDR');
            $table->string('billing_interval', 20)->default('monthly');
            $table->bigInteger('fixed_price')->default(0);
            $table->bigInteger('base_fee')->default(0);
            $table->bigInteger('price_per_employee')->default(0);
            $table->bigInteger('office_employee_price')->default(0);
            $table->bigInteger('factory_operator_price')->default(0);
            $table->bigInteger('minimum_charge')->default(0);
            $table->unsignedInteger('included_employees')->default(0);
            $table->json('volume_tiers')->nullable();
            $table->string('transition_policy', 25)->default('new_only'); // new_only, next_renewal, selected_tenants
            $table->date('effective_date')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('retired_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['subscription_plan_id', 'status'], 'pricing_ver_plan_status_idx');
            $table->index(['tenant_id', 'status'], 'pricing_ver_tenant_status_idx');
        });

        Schema::create('pricing_scenarios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name', 140);
            $table->string('label', 40)->default('base_case');
            $table->string('status', 20)->default('active');
            $table->string('calculation_version', 20)->default('v1.0');
            $table->json('plans_input');
            $table->json('expenses_input');
            $table->json('assumptions_input');
            $table->json('projection_input')->nullable();
            $table->json('summary_output')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'pricing_scenarios_status_idx');
        });

        Schema::create('tenant_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->foreignId('pricing_version_id')->nullable()->constrained('pricing_versions')->nullOnDelete();
            $table->string('status', 30)->default('active'); // trialing, active, past_due, grace_period, suspended, cancellation_scheduled, cancelled, expired
            $table->string('billing_interval', 20)->default('monthly');
            $table->string('quantity_policy', 25)->default('period_end'); // period_start, period_end, max_active, contracted_seats
            $table->string('quota_policy', 20)->default('monitor_only'); // monitor_only, warning_only, enforced
            $table->unsignedInteger('contracted_seats')->default(0);
            $table->unsignedTinyInteger('anchor_day')->default(1);
            $table->date('current_period_start')->nullable();
            $table->date('current_period_end')->nullable();
            $table->timestamp('next_renewal_at')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('grace_ends_at')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->json('agreed_pricing_snapshot')->nullable();
            $table->json('pending_change')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'tenant_subs_tenant_status_idx');
        });

        Schema::create('saas_invoice_line_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('saas_invoice_id')->constrained('saas_invoices')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('item_type', 30); // subscription, addon_recurring, one_time, discount, proration, credit, tax
            $table->string('description', 200);
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('unit_price')->default(0);
            $table->bigInteger('amount')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['saas_invoice_id'], 'saas_inv_lines_inv_idx');
        });

        Schema::create('saas_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('saas_invoice_id')->constrained('saas_invoices')->cascadeOnDelete();
            $table->string('payment_method', 30)->default('manual_transfer');
            $table->string('provider_reference', 120)->nullable()->unique();
            $table->bigInteger('amount')->default(0);
            $table->string('currency', 10)->default('IDR');
            $table->string('status', 30)->default('pending_verification');
            $table->string('evidence_path', 255)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->text('reconciliation_note')->nullable();
            $table->string('correlation_id', 64)->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status'], 'saas_payments_tenant_status_idx');
            $table->index(['saas_invoice_id', 'status'], 'saas_payments_inv_status_idx');
        });

        Schema::create('saas_payment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('saas_invoice_id')->nullable()->constrained('saas_invoices')->nullOnDelete();
            $table->foreignId('saas_payment_id')->nullable()->constrained('saas_payments')->nullOnDelete();
            $table->string('provider', 40);
            $table->string('provider_event_id', 120)->unique();
            $table->string('event_type', 60);
            $table->string('status', 30)->default('received');
            $table->bigInteger('amount')->default(0);
            $table->string('currency', 10)->default('IDR');
            $table->boolean('signature_valid')->default(false);
            $table->json('payload_summary')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('billing_discounts', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->string('discount_type', 25)->default('percentage'); // percentage (bps), fixed (IDR), volume, interval
            $table->bigInteger('value')->default(0);
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('redemptions_count')->default(0);
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->boolean('first_invoice_only')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('billing_discount_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('billing_discount_id')->constrained('billing_discounts')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('saas_invoice_id')->constrained('saas_invoices')->cascadeOnDelete();
            $table->bigInteger('amount_discounted')->default(0);
            $table->timestamps();

            $table->unique(['billing_discount_id', 'saas_invoice_id'], 'discount_inv_unique');
        });

        Schema::create('billing_addons', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 120);
            $table->string('addon_type', 20)->default('recurring'); // recurring, one_time
            $table->string('module_key', 60)->nullable();
            $table->bigInteger('unit_price')->default(0);
            $table->string('currency', 10)->default('IDR');
            $table->boolean('is_active')->default(true);
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::table('saas_invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('saas_invoices', 'tenant_subscription_id')) {
                $table->foreignId('tenant_subscription_id')->nullable()->after('tenant_id');
            }
            if (! Schema::hasColumn('saas_invoices', 'pricing_version_id')) {
                $table->foreignId('pricing_version_id')->nullable()->after('tenant_subscription_id');
            }
            if (! Schema::hasColumn('saas_invoices', 'currency')) {
                $table->string('currency', 10)->default('IDR')->after('amount');
            }
            if (! Schema::hasColumn('saas_invoices', 'subtotal')) {
                $table->bigInteger('subtotal')->default(0)->after('currency');
            }
            if (! Schema::hasColumn('saas_invoices', 'discount_total')) {
                $table->bigInteger('discount_total')->default(0)->after('subtotal');
            }
            if (! Schema::hasColumn('saas_invoices', 'tax_rate_bps')) {
                $table->unsignedInteger('tax_rate_bps')->default(0)->after('discount_total');
            }
            if (! Schema::hasColumn('saas_invoices', 'tax_total')) {
                $table->bigInteger('tax_total')->default(0)->after('tax_rate_bps');
            }
            if (! Schema::hasColumn('saas_invoices', 'credit_applied')) {
                $table->bigInteger('credit_applied')->default(0)->after('tax_total');
            }
            if (! Schema::hasColumn('saas_invoices', 'amount_paid')) {
                $table->bigInteger('amount_paid')->default(0)->after('credit_applied');
            }
            if (! Schema::hasColumn('saas_invoices', 'outstanding_balance')) {
                $table->bigInteger('outstanding_balance')->default(0)->after('amount_paid');
            }
            if (! Schema::hasColumn('saas_invoices', 'billable_snapshot')) {
                $table->json('billable_snapshot')->nullable()->after('outstanding_balance');
            }
            if (! Schema::hasColumn('saas_invoices', 'idempotency_key')) {
                $table->string('idempotency_key', 120)->nullable()->unique()->after('billable_snapshot');
            }
            if (! Schema::hasColumn('saas_invoices', 'issued_at')) {
                $table->timestamp('issued_at')->nullable()->after('idempotency_key');
            }
            if (! Schema::hasColumn('saas_invoices', 'voided_at')) {
                $table->timestamp('voided_at')->nullable()->after('issued_at');
            }
            if (! Schema::hasColumn('saas_invoices', 'correlation_id')) {
                $table->string('correlation_id', 64)->nullable()->after('voided_at');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_addons');
        Schema::dropIfExists('billing_discount_redemptions');
        Schema::dropIfExists('billing_discounts');
        Schema::dropIfExists('saas_payment_events');
        Schema::dropIfExists('saas_payments');
        Schema::dropIfExists('saas_invoice_line_items');
        Schema::dropIfExists('tenant_subscriptions');
        Schema::dropIfExists('pricing_scenarios');
        Schema::dropIfExists('pricing_versions');
    }
};
