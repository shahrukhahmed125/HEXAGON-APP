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
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('customer_id')->constrained()->onDelete('cascade');
            $table->date('period_start');
            $table->date('period_end')->nullable();
            $table->date('issue_date');
            $table->date('due_date');
            $table->decimal('amount', 10, 2);
            $table->enum('status', ['draft', 'unpaid', 'paid', 'void'])->default('unpaid');
            $table->string('method')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->text('note')->nullable();
            $table->boolean('auto')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
