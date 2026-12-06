<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $t) {
            $t->id();
            $t->string('psp_ref', 64)->unique();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('qr_code_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('settlement_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('amount', 14, 2);
            $t->decimal('mdr_amount', 14, 2)->default(0);
            $t->decimal('net_amount', 14, 2)->default(0);
            $t->string('currency', 3)->default('BDT');
            $t->string('channel', 30);
            $t->string('payer_name', 100)->nullable();
            $t->string('payer_account', 30)->nullable();
            $t->string('status', 10)->index();
            $t->timestamp('paid_at')->nullable()->index();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
