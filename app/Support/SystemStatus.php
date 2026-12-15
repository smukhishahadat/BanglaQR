<?php

namespace App\Support;

use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the "System online" pill in the top bar reflects: database, queue worker and webhook health. */
class SystemStatus
{
    /** @return array{ok:bool,label:string,issues:list<string>} */
    public static function summary(): array
    {
        return Cache::remember('system-status', 30, function () {
            try {
                DB::connection()->getPdo();
            } catch (\Throwable) {
                return ['ok' => false, 'label' => 'Database unreachable', 'issues' => ['The database cannot be reached.']];
            }

            $issues = [];

            try {
                if (Schema::hasTable('jobs') && DB::table('jobs')->where('created_at', '<', now()->subMinutes(10)->timestamp)->exists()) {
                    $issues[] = 'Queued jobs have been waiting over 10 minutes. Is the queue worker running?';
                }
                if (Schema::hasTable('failed_jobs') && DB::table('failed_jobs')->where('failed_at', '>=', now()->subHour())->exists()) {
                    $issues[] = 'Queue jobs failed in the last hour.';
                }
                if (WebhookDelivery::where('status', 'failed')->where('updated_at', '>=', now()->subHour())->exists()) {
                    $issues[] = 'Partner webhooks failed in the last hour.';
                }
            } catch (\Throwable) {
                // A missing optional table must not take the page down.
            }

            return ['ok' => $issues === [], 'label' => $issues === [] ? 'System online' : 'Needs attention', 'issues' => $issues];
        });
    }
}
