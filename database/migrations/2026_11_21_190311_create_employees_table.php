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
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('code')->unique();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('kind', ['worker', 'supervisor'])->default('worker');
            $table->string('job_title');
            $table->string('cnic')->nullable();
            $table->date('dob')->nullable();
            $table->string('address')->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_phone')->nullable();
            $table->date('join_date')->nullable();
            $table->decimal('salary', 10, 2)->default(0);
            $table->enum('police_status', ['pending', 'verified'])->default('pending');
            $table->string('police_ref')->nullable();
            $table->date('police_date')->nullable();
            $table->foreignId('photo')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
