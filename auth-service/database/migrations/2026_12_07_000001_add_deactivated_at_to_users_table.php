<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Track explicit admin deactivation timestamps separately from initial
     * pre-activation onboarding (is_active = false, is_password_changed = false).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('deactivated_at')->nullable()->after('is_active')->index();
        });

        DB::table('users')
            ->where('is_active', false)
            ->where('is_password_changed', true)
            ->whereNull('deactivated_at')
            ->update(['deactivated_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['deactivated_at']);
            $table->dropColumn('deactivated_at');
        });
    }
};
