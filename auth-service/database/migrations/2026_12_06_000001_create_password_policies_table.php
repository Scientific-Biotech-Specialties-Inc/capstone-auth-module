<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('password_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('min_length')->default(12);
            $table->unsignedInteger('temp_password_expiry_hours')->default(48);
            $table->unsignedInteger('max_password_age_days')->default(90);
            $table->unsignedInteger('password_history_count')->default(5);
            $table->unsignedInteger('change_cooldown_hours')->default(24);
            $table->unsignedInteger('force_change_window_minutes')->default(15);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('password_policies')->insert([
            'min_length' => 12,
            'temp_password_expiry_hours' => 48,
            'max_password_age_days' => 90,
            'password_history_count' => 5,
            'change_cooldown_hours' => 24,
            'force_change_window_minutes' => 15,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('password_policies');
    }
};
