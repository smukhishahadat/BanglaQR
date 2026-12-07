<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $t) {
            $t->foreignId('assigned_to')->nullable()->after('review_note')->constrained('users')->nullOnDelete();
            $t->timestamp('assigned_at')->nullable()->after('assigned_to');
            $t->json('kyc_checks')->nullable()->after('assigned_at');
        });

        Schema::create('onboarding_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 30);
            $t->string('note', 500)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_events');
        Schema::table('merchants', function (Blueprint $t) {
            $t->dropConstrainedForeignId('assigned_to');
            $t->dropColumn(['assigned_at', 'kyc_checks']);
        });
    }
};
