<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $t) {
            $t->id();
            $t->string('name', 100);
            $t->string('contact_email', 150)->nullable();
            $t->string('key_prefix', 20);                 // first characters of the key, for display only
            $t->string('key_hash', 64)->unique();         // sha256 of the key; the key itself is never stored
            $t->json('scopes');
            $t->json('allowed_ips')->nullable();
            $t->unsignedInteger('rate_limit')->default(60);   // requests per minute
            $t->string('webhook_url', 255)->nullable();
            $t->text('webhook_secret')->nullable();       // encrypted
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_used_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('api_client_merchant', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['api_client_id', 'merchant_id']);
        });

        Schema::create('api_webhook_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('api_client_id')->constrained()->cascadeOnDelete();
            $t->string('event', 40);
            $t->json('payload');
            $t->string('status', 10)->default('pending')->index();   // pending | delivered | failed
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedSmallInteger('response_code')->nullable();
            $t->string('last_error', 255)->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
        });

        Schema::table('qr_codes', function (Blueprint $t) {
            $t->string('public_id', 26)->nullable()->unique()->after('id');
            $t->foreignId('api_client_id')->nullable()->after('merchant_id')->constrained()->nullOnDelete();
            $t->string('external_ref', 64)->nullable()->after('reference');
            $t->unique(['api_client_id', 'external_ref']);
        });

        DB::table('qr_codes')->whereNull('public_id')->orderBy('id')->each(
            fn ($row) => DB::table('qr_codes')->where('id', $row->id)->update(['public_id' => (string) Str::ulid()])
        );
    }

    public function down(): void
    {
        Schema::table('qr_codes', function (Blueprint $t) {
            $t->dropUnique(['api_client_id', 'external_ref']);
            $t->dropUnique(['public_id']);
            $t->dropConstrainedForeignId('api_client_id');
            $t->dropColumn(['public_id', 'external_ref']);
        });
        Schema::dropIfExists('api_webhook_deliveries');
        Schema::dropIfExists('api_client_merchant');
        Schema::dropIfExists('api_clients');
    }
};
