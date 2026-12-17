<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'office_location_id')) {
                $table->foreignId('office_location_id')->nullable()->after('department_id')->constrained('office_locations')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'access_scope')) {
                $table->string('access_scope', 24)->default('self')->after('account_type');
                // platform | tenant | department | location | direct_reports | self
            }
        });

        Schema::table('company_roles', function (Blueprint $table): void {
            if (! Schema::hasColumn('company_roles', 'default_scope')) {
                $table->string('default_scope', 24)->default('self')->after('portal_access');
            }
            if (! Schema::hasColumn('company_roles', 'workspace_type')) {
                $table->string('workspace_type', 24)->default('office')->after('default_scope');
                // all | office | factory
            }
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            if (! Schema::hasColumn('audit_logs', 'entity_type')) {
                $table->string('entity_type', 60)->nullable()->after('action');
            }
            if (! Schema::hasColumn('audit_logs', 'entity_id')) {
                $table->unsignedBigInteger('entity_id')->nullable()->after('entity_type');
            }
            if (! Schema::hasColumn('audit_logs', 'ip_address')) {
                $table->string('ip_address', 45)->nullable()->after('details');
            }
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            foreach (['ip_address', 'entity_id', 'entity_type'] as $col) {
                if (Schema::hasColumn('audit_logs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('company_roles', function (Blueprint $table): void {
            foreach (['workspace_type', 'default_scope'] as $col) {
                if (Schema::hasColumn('company_roles', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'office_location_id')) {
                $table->dropConstrainedForeignId('office_location_id');
            }
            if (Schema::hasColumn('users', 'access_scope')) {
                $table->dropColumn('access_scope');
            }
        });
    }
};
