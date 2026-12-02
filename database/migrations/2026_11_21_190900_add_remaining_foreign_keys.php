<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreign('photo')->references('id')->on('files')->nullOnDelete();
        });

        Schema::table('cars', function (Blueprint $table) {
            $table->foreign('photo')->references('id')->on('files')->nullOnDelete();
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->foreign('before_photo')->references('id')->on('files')->nullOnDelete();
            $table->foreign('after_photo')->references('id')->on('files')->nullOnDelete();
            $table->foreign('absent_photo')->references('id')->on('files')->nullOnDelete();
            $table->foreign('employee_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('pressure_recs', function (Blueprint $table) {
            $table->foreign('visit_id')->references('id')->on('visits')->nullOnDelete();
            $table->foreign('employee_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('photo')->references('id')->on('files')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropForeign(['photo']);
        });

        Schema::table('cars', function (Blueprint $table) {
            $table->dropForeign(['photo']);
        });

        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['before_photo']);
            $table->dropForeign(['after_photo']);
            $table->dropForeign(['absent_photo']);
            $table->dropForeign(['employee_id']);
        });

        Schema::table('pressure_recs', function (Blueprint $table) {
            $table->dropForeign(['visit_id']);
            $table->dropForeign(['employee_id']);
            $table->dropForeign(['photo']);
        });
    }
};
