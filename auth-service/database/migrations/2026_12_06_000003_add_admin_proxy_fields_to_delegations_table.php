<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delegations', function (Blueprint $table): void {
            $table->unsignedBigInteger('delegator_user_id')->nullable()->change();
            $table->string('delegation_type', 32)->default('self')->after('status');
            $table->foreignId('created_by_user_id')->nullable()->after('delegation_type')->constrained('users')->nullOnDelete();
            $table->string('reason', 500)->nullable()->after('created_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('delegations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by_user_id');
            $table->dropColumn(['delegation_type', 'reason']);
            $table->unsignedBigInteger('delegator_user_id')->nullable(false)->change();
        });
    }
};
