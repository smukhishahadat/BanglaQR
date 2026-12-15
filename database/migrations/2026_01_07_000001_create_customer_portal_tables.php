<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "customer" now means the person who pays. Merchant owners, who used to have role "customer", become "merchant".
        DB::table('users')->where('role', 'customer')->update(['role' => 'merchant']);

        Schema::create('customer_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('monthly_limit', 14, 2)->default(50000);
            $t->decimal('per_payment_limit', 14, 2)->default(20000);
            $t->string('pin_hash')->nullable();
            $t->unsignedSmallInteger('pin_attempts')->default(0);
            $t->timestamp('pin_locked_until')->nullable();
            $t->boolean('payments_paused')->default(false);
            $t->timestamps();
        });

        Schema::create('payment_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10);                 // wallet | bank
            $t->string('provider', 60);             // bKash, Nagad, ... or the bank name
            $t->string('channel', 20);              // bkash | nagad | rocket | upay | bank_app
            $t->string('label', 60);                // Mobile wallet, Bank account A
            $t->string('holder_name', 100);
            $t->string('last4', 4);                 // the full number is never stored
            $t->boolean('is_default')->default(false);
            $t->string('status', 10)->default('pending');   // pending | active
            $t->string('verification_hash')->nullable();
            $t->timestamp('verification_expires_at')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });

        Schema::create('saved_merchants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'merchant_id']);
        });

        Schema::create('disputes', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 24)->unique();
            $t->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();       // the customer who raised it
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->string('reason', 20);
            $t->text('details')->nullable();
            $t->string('status', 14)->default('open')->index();    // open | under_review | resolved | rejected
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->string('resolution_note', 500)->nullable();
            $t->foreignId('refund_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });

        Schema::table('transactions', function (Blueprint $t) {
            $t->foreignId('customer_id')->nullable()->after('qr_code_id')->constrained('users')->nullOnDelete();
            $t->foreignId('payment_account_id')->nullable()->after('customer_id')->constrained('payment_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('payment_account_id');
            $t->dropConstrainedForeignId('customer_id');
        });
        Schema::dropIfExists('disputes');
        Schema::dropIfExists('saved_merchants');
        Schema::dropIfExists('payment_accounts');
        Schema::dropIfExists('customer_profiles');
    }
};
