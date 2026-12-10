<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchants', function (Blueprint $t) {
            $t->foreignId('onboarded_by')->nullable()->after('assigned_at')->constrained('users')->nullOnDelete();
            $t->string('channel', 12)->default('self')->after('onboarded_by');   // self | dashboard
            $t->decimal('proposed_mdr', 5, 2)->nullable()->after('channel');
            $t->timestamp('submitted_at')->nullable()->after('proposed_mdr');
        });
    }

    public function down(): void
    {
        Schema::table('merchants', function (Blueprint $t) {
            $t->dropConstrainedForeignId('onboarded_by');
            $t->dropColumn(['channel', 'proposed_mdr', 'submitted_at']);
        });
    }
};
