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
        Schema::create('cars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->string('plate')->unique();
            $table->string('make');
            $table->string('model');
            $table->enum('body_type', ['sedan', 'suv', 'hatchback', 'crossover', 'pickup', 'van'])->default('sedan');
            $table->string('color');
            $table->integer('year');
            $table->foreignId('site_id')->nullable()->constrained()->nullOnDelete();
            $table->string('parking')->nullable();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('slot')->default('09:00');
            $table->string('interior_days')->nullable();
            $table->foreignId('perfume_id')->nullable();
            $table->text('instructions')->nullable();
            $table->timestamp('last_interior')->nullable();
            $table->foreignId('photo')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cars');
    }
};
