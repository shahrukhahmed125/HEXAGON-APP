<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->decimal('monthly_fee', 10, 2)->nullable()->after('auto_renew');
            $table->text('notes')->nullable()->after('monthly_fee');
            $table->string('referred_by')->nullable()->after('notes');
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['monthly_fee', 'notes', 'referred_by']);
            $table->dropSoftDeletes();
        });
    }
};
