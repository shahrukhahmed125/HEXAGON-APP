<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('police_doc')->nullable()->after('police_date');
            $table->text('notes')->nullable()->after('police_doc');
            $table->enum('police_status', ['pending', 'verified', 'expired'])->default('pending')->change();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['police_doc', 'notes']);
            $table->enum('police_status', ['pending', 'verified'])->default('pending')->change();
        });
    }
};
