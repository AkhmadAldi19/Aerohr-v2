<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factory_shift_plans', function (Blueprint $table): void {
            $table->text('material_machine_notes')->nullable()->after('work_instructions');
            $table->text('safety_notes')->nullable()->after('material_machine_notes');
        });

        Schema::table('factory_shift_logs', function (Blueprint $table): void {
            $table->unsignedInteger('reject_output')->default(0)->after('actual_output');
            $table->string('quality_status', 40)->default('Lulus QC')->after('reject_output');
            $table->unsignedInteger('downtime_minutes')->default(0)->after('quality_status');
            $table->string('downtime_reason', 255)->nullable()->after('downtime_minutes');
            $table->text('operator_notes')->nullable()->after('downtime_reason');
        });

        Schema::table('factory_safety_incidents', function (Blueprint $table): void {
            $table->foreignId('pic_id')->nullable()->after('reported_by')->constrained('users')->nullOnDelete();
        });

        Schema::table('factory_shift_handovers', function (Blueprint $table): void {
            $table->text('machine_condition')->nullable()->after('unresolved_issues');
            $table->text('quality_issues')->nullable()->after('machine_condition');
            $table->text('safety_issues')->nullable()->after('quality_issues');
            $table->text('operator_notes')->nullable()->after('safety_issues');
            $table->text('supervisor_notes')->nullable()->after('operator_notes');
        });
    }

    public function down(): void
    {
        Schema::table('factory_shift_handovers', function (Blueprint $table): void {
            $table->dropColumn(['machine_condition', 'quality_issues', 'safety_issues', 'operator_notes', 'supervisor_notes']);
        });

        Schema::table('factory_safety_incidents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('pic_id');
        });

        Schema::table('factory_shift_logs', function (Blueprint $table): void {
            $table->dropColumn(['reject_output', 'quality_status', 'downtime_minutes', 'downtime_reason', 'operator_notes']);
        });

        Schema::table('factory_shift_plans', function (Blueprint $table): void {
            $table->dropColumn(['material_machine_notes', 'safety_notes']);
        });
    }
};
