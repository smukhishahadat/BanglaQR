<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settlements', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 30)->unique();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->timestamp('period_start')->nullable();
            $t->timestamp('period_end')->nullable();
            $t->unsignedInteger('txn_count')->default(0);
            $t->decimal('gross_amount', 14, 2)->default(0);
            $t->decimal('mdr_amount', 14, 2)->default(0);
            $t->decimal('net_amount', 14, 2)->default(0);
            $t->string('status', 10)->default('pending')->index();
            $t->string('bank_reference', 60)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settlements');
    }
};
