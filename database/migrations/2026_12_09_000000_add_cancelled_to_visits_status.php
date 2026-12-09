<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->enum('status', ['scheduled', 'in_progress', 'done', 'absent', 'missed', 'cancelled'])->default('scheduled')->change();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->enum('status', ['scheduled', 'in_progress', 'done', 'absent', 'missed'])->default('scheduled')->change();
        });
    }
};
