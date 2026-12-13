<?php

namespace Database\Seeders;

use App\Models\ApiClient;
use App\Models\Merchant;
use Illuminate\Database\Seeder;

/** Creates a demo API client linked to the approved merchants and prints its key once. Skipped in production. */
class PartnerApiDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction() || ApiClient::where('name', 'Demo Marketplace')->exists()) {
            return;
        }

        [$plain, $prefix, $hash] = ApiClient::issueKey();

        $client = ApiClient::create([
            'name' => 'Demo Marketplace', 'contact_email' => 'tech@demo-marketplace.test',
            'key_prefix' => $prefix, 'key_hash' => $hash,
            'scopes' => array_keys(ApiClient::SCOPES), 'rate_limit' => 120,
        ]);
        $client->merchants()->sync(Merchant::where('status', Merchant::APPROVED)->pluck('id'));

        $this->command?->info("Demo partner API key (shown once): {$plain}");
        $this->command?->info('Try: curl -H "Authorization: Bearer <key>" http://127.0.0.1:8000/api/partner/v1/merchants');
    }
}
