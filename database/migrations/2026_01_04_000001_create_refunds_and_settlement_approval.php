<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('settlements', function (Blueprint $t) {
            $t->decimal('refund_amount', 14, 2)->default(0)->after('mdr_amount');
            $t->foreignId('generated_by')->nullable()->after('processed_by')->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->after('generated_by')->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable()->after('approved_by');
            $t->string('hold_reason', 255)->nullable()->after('approved_at');
        });

        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 30)->unique();
            $t->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->decimal('amount', 14, 2);              // returned to the payer
            $t->decimal('mdr_returned', 14, 2)->default(0);   // MDR given back to the merchant
            $t->decimal('merchant_debit', 14, 2);      // amount - mdr_returned, recovered from settlement
            $t->string('reason', 255);
            $t->string('status', 12)->default('requested')->index();   // requested | approved | rejected | refunded
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('requested_via', 12)->default('merchant');       // merchant | backoffice
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->string('psp_refund_ref', 64)->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('settlement_id')->nullable()->constrained()->nullOnDelete();   // set when recovered from a settlement
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::table('settlements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('generated_by');
            $t->dropConstrainedForeignId('approved_by');
            $t->dropColumn(['refund_amount', 'approved_at', 'hold_reason']);
        });
    }
};
