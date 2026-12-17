<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outlets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('address', 255)->nullable();
            $t->string('status', 10)->default('active');   // active | closed
            $t->timestamps();
        });

        Schema::create('cashiers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('outlet_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('counter', 40);                       // what the portal shows: "Counter 1"
            $t->string('phone', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        // A QR code placed at a counter attributes every payment made on it to that outlet and cashier.
        Schema::table('qr_codes', function (Blueprint $t) {
            $t->foreignId('outlet_id')->nullable()->after('api_client_id')->constrained()->nullOnDelete();
            $t->foreignId('cashier_id')->nullable()->after('outlet_id')->constrained()->nullOnDelete();
        });

        Schema::table('transactions', function (Blueprint $t) {
            $t->foreignId('outlet_id')->nullable()->after('payment_account_id')->constrained()->nullOnDelete();
            $t->foreignId('cashier_id')->nullable()->after('outlet_id')->constrained()->nullOnDelete();
            $t->index(['merchant_id', 'outlet_id', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $t) {
            $t->dropIndex(['merchant_id', 'outlet_id', 'paid_at']);
            $t->dropConstrainedForeignId('cashier_id');
            $t->dropConstrainedForeignId('outlet_id');
        });
        Schema::table('qr_codes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cashier_id');
            $t->dropConstrainedForeignId('outlet_id');
        });
        Schema::dropIfExists('cashiers');
        Schema::dropIfExists('outlets');
    }
};
