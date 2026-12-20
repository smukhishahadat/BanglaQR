<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "officer" now means the field Acquiring Officer. The earlier operations and risk officer is role "risk".
        DB::table('users')->where('role', 'officer')->update(['role' => 'risk']);

        Schema::create('officer_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('employee_id', 20)->unique();
            $t->string('branch', 80)->default('Head office');
            $t->string('city', 60)->default('Dhaka');
            $t->unsignedInteger('monthly_target')->default(0);                // approvals per month
            $t->decimal('commission_per_approval', 10, 2)->default(0);
            $t->decimal('commission_per_qr', 10, 2)->default(0);
            $t->timestamps();
        });

        Schema::table('merchants', function (Blueprint $t) {
            $t->json('docs_received')->nullable()->after('proposed_mdr');     // documents the officer has collected
            $t->timestamp('field_verified_at')->nullable()->after('docs_received');
            $t->foreignId('field_verified_by')->nullable()->after('field_verified_at')->constrained('users')->nullOnDelete();
            $t->string('field_note', 500)->nullable()->after('field_verified_by');
        });

        Schema::table('qr_codes', function (Blueprint $t) {
            $t->foreignId('issued_by')->nullable()->after('cashier_id')->constrained('users')->nullOnDelete();
            $t->timestamp('delivered_at')->nullable()->after('issued_by');     // stand handed over to the merchant
        });

        Schema::create('field_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('officer_id')->constrained('users')->cascadeOnDelete();
            $t->string('purpose', 20);                                         // field_verification | qr_delivery | training | follow_up
            $t->timestamp('scheduled_at');
            $t->string('status', 10)->default('scheduled')->index();           // scheduled | done | cancelled
            $t->string('outcome', 500)->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('terminal_requests', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();
            $t->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $t->string('type', 20);                                            // qr_stand | soundbox | pos
            $t->unsignedSmallInteger('quantity')->default(1);
            $t->string('notes', 255)->nullable();
            $t->string('status', 12)->default('requested')->index();           // requested | approved | dispatched | delivered | rejected
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->string('response_note', 255)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_requests');
        Schema::dropIfExists('field_visits');
        Schema::table('qr_codes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('issued_by');
            $t->dropColumn('delivered_at');
        });
        Schema::table('merchants', function (Blueprint $t) {
            $t->dropConstrainedForeignId('field_verified_by');
            $t->dropColumn(['docs_received', 'field_verified_at', 'field_note']);
        });
        Schema::dropIfExists('officer_profiles');
    }
};
