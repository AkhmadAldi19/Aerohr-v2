<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('period_label', 80); // e.g., Q4 2026
            $table->unsignedTinyInteger('score')->default(85); // 0-100
            $table->string('rating', 40)->default('Baik'); // Sangat Baik | Baik | Cukup | Perlu Bimbingan
            $table->text('goals_achieved')->nullable();
            $table->text('feedback')->nullable();
            $table->string('status', 24)->default('Final'); // Draft | Final
            $table->timestamps();
        });

        Schema::create('company_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('asset_code', 50);
            $table->string('name', 140);
            $table->string('category', 60)->default('Laptop'); // Laptop | HP Kerja | ID Card | Seragam/APD | Kendaraan | Lainnya
            $table->string('serial_number', 100)->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('assigned_at')->nullable();
            $table->string('condition', 32)->default('Baik'); // Baik | Perlu Servis | Rusak
            $table->string('status', 32)->default('Tersedia'); // Tersedia | Dipinjam | Dikembalikan
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'asset_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_assets');
        Schema::dropIfExists('performance_reviews');
    }
};
