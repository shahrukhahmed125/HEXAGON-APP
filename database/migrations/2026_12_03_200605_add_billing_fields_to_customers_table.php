<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (!Schema::hasColumn('customers', 'suspended_at')) {
                $table->timestamp('suspended_at')->nullable()->after('auto_renew');
            }
            if (!Schema::hasColumn('customers', 'reminded_for')) {
                $table->date('reminded_for')->nullable()->after('suspended_at');
            }
            if (!Schema::hasColumn('customers', 'paused_site')) {
                $table->unsignedBigInteger('paused_site')->nullable()->after('reminded_for');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['suspended_at', 'reminded_for', 'paused_site']);
        });
    }
};
