<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Master Permissions Catalog (granular technical permissions in DB)
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('group_key', 40);
            $table->string('label', 160);
            $table->boolean('is_sensitive')->default(false);
            $table->timestamps();
        });

        // 2. Positions / Jabatan (explicitly separated from technical RBAC Role)
        Schema::create('positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->string('code', 32);
            $table->string('name', 120);
            $table->unsignedTinyInteger('level')->default(3); // 1=Director, 2=Manager, 3=Supervisor/Lead, 4=Staff/Operator
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
        });

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'position_id')) {
                $table->foreignId('position_id')->nullable()->after('department_id')->constrained('positions')->nullOnDelete();
            }
        });

        // 3. Approval Authorities (dynamic per-tenant approval matrix)
        Schema::create('approval_authorities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('workflow_type', 32); // leave | overtime | claim | payroll | offboarding
            $table->unsignedTinyInteger('stage_order')->default(1);
            $table->string('stage_name', 80);
            $table->string('approver_role_slug', 60);
            $table->unsignedBigInteger('min_amount')->nullable();
            $table->unsignedBigInteger('max_amount')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'workflow_type', 'stage_order'], 'approval_auth_tenant_wf_stage_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_authorities');

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'position_id')) {
                $table->dropConstrainedForeignId('position_id');
            }
        });

        Schema::dropIfExists('positions');
        Schema::dropIfExists('permissions');
    }
};
