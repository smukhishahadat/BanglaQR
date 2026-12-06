<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('merchant_code', 20)->unique();
            $t->string('business_name', 120);
            $t->string('business_type', 60)->nullable();
            $t->string('mcc', 4)->default('5999');
            $t->string('trade_license_no', 50)->nullable();
            $t->string('nid_no', 20)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('address')->nullable();
            $t->string('city', 60)->default('Dhaka');
            $t->string('status', 20)->default('pending')->index();
            $t->decimal('mdr_percent', 5, 2)->default(1.50);
            $t->string('bank_name', 80)->nullable();
            $t->string('bank_branch', 80)->nullable();
            $t->string('bank_account_name', 120)->nullable();
            $t->string('bank_account_no', 40)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchants');
    }
};
