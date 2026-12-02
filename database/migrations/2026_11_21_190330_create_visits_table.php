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
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_id')->constrained()->onDelete('cascade');
            $table->date('date');
            $table->enum('kind', ['daily', 'night'])->default('daily');
            $table->string('slot')->default('09:00');
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_id')->nullable();
            $table->enum('status', ['scheduled', 'in_progress', 'done', 'absent', 'missed'])->default('scheduled');
            $table->boolean('interior_due')->default(false);
            $table->boolean('interior_done')->nullable();
            $table->text('interior_note')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('before_photo')->nullable();
            $table->foreignId('after_photo')->nullable();
            $table->foreignId('absent_photo')->nullable();
            $table->text('note')->nullable();
            $table->integer('rating')->nullable();
            $table->text('rating_note')->nullable();
            $table->timestamp('rated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
