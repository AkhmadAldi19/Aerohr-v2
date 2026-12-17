<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'employment_status')) {
                $table->string('employment_status', 32)->default('Aktif')->after('is_active');
            }
            if (! Schema::hasColumn('users', 'exit_date')) {
                $table->date('exit_date')->nullable()->after('employment_status');
            }
        });

        Schema::create('offboarding_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->string('exit_type', 32); // Resign | Habis Kontrak | PHK
            $table->date('last_working_day');
            $table->text('reason');
            $table->string('status', 32)->default('Proses HR'); // Menunggu Manager | Proses HR | Selesai | Dibatalkan
            $table->json('checklist')->nullable();
            $table->string('hr_note', 255)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offboarding_cases');

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'exit_date')) {
                $table->dropColumn('exit_date');
            }
            if (Schema::hasColumn('users', 'employment_status')) {
                $table->dropColumn('employment_status');
            }
        });
    }
};
