<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->longText('items')->nullable()->after('period_end');
            $table->unsignedInteger('subtotal')->default(0)->after('items');
            $table->unsignedInteger('discount')->default(0)->after('subtotal');
            $table->string('discount_note', 120)->nullable()->after('discount');
            $table->unsignedInteger('total')->default(0)->after('discount_note');
            $table->string('pay_ref', 80)->nullable()->after('method');
            $table->timestamp('emailed_at')->nullable()->after('pay_ref');
            $table->timestamp('receipt_emailed_at')->nullable()->after('emailed_at');
            $table->timestamp('wa_sent_at')->nullable()->after('auto');
            $table->unsignedInteger('penalties')->default(0)->after('wa_sent_at');
            $table->boolean('fees_waived')->default(false)->after('penalties');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn([
                'items', 'subtotal', 'discount', 'discount_note', 'total',
                'pay_ref', 'emailed_at', 'receipt_emailed_at', 'wa_sent_at',
                'penalties', 'fees_waived',
            ]);
        });
    }
};
