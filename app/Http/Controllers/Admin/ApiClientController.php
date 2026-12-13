<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendPartnerWebhook;
use App\Models\ApiClient;
use App\Models\Merchant;
use App\Models\WebhookDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ApiClientController extends Controller
{
    public function index(): View
    {
        return view('admin.api-clients.index', [
            'clients' => ApiClient::withCount(['merchants', 'qrCodes'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.api-clients.form', ['client' => null, 'merchants' => $this->merchants()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        [$plain, $prefix, $hash] = ApiClient::issueKey();

        $client = ApiClient::create($this->attributes($data) + [
            'key_prefix' => $prefix,
            'key_hash' => $hash,
            'created_by' => $request->user()->id,
            'webhook_secret' => filled($data['webhook_url'] ?? null) ? 'whsec_'.Str::random(32) : null,
        ]);
        $client->merchants()->sync($data['merchant_ids'] ?? []);

        return redirect()->route('admin.api-clients.show', $client)
            ->with('status', 'API client created.')->with('new_key', $plain);
    }

    public function show(ApiClient $apiClient): View
    {
        return view('admin.api-clients.show', [
            'client' => $apiClient->loadCount('qrCodes'),
            'merchants' => $apiClient->merchants()->orderBy('business_name')->get(),
            'recentQr' => $apiClient->qrCodes()->with('merchant')->latest('id')->take(10)->get(),
            'deliveries' => $apiClient->deliveries()->latest('id')->take(15)->get(),
        ]);
    }

    public function edit(ApiClient $apiClient): View
    {
        return view('admin.api-clients.form', ['client' => $apiClient->load('merchants'), 'merchants' => $this->merchants()]);
    }

    public function update(Request $request, ApiClient $apiClient): RedirectResponse
    {
        $data = $this->validated($request);

        $secret = $apiClient->webhook_secret;
        if (blank($data['webhook_url'] ?? null)) {
            $secret = null;
        } elseif (blank($secret)) {
            $secret = 'whsec_'.Str::random(32);
        }

        $apiClient->update($this->attributes($data) + ['webhook_secret' => $secret]);
        $apiClient->merchants()->sync($data['merchant_ids'] ?? []);

        return redirect()->route('admin.api-clients.show', $apiClient)->with('status', 'API client updated.');
    }

    /** Issues a new key and invalidates the old one immediately. */
    public function rotate(ApiClient $apiClient): RedirectResponse
    {
        [$plain, $prefix, $hash] = ApiClient::issueKey();
        $apiClient->update(['key_prefix' => $prefix, 'key_hash' => $hash]);

        return redirect()->route('admin.api-clients.show', $apiClient)
            ->with('status', 'New key issued. The previous key no longer works.')->with('new_key', $plain);
    }

    public function toggle(ApiClient $apiClient): RedirectResponse
    {
        $apiClient->update(['is_active' => ! $apiClient->is_active]);

        return back()->with('status', $apiClient->is_active ? 'API client re-enabled.' : 'API client revoked. Its key stops working immediately.');
    }

    public function resend(ApiClient $apiClient, WebhookDelivery $delivery): RedirectResponse
    {
        abort_unless($delivery->api_client_id === $apiClient->id, 404);

        $delivery->update(['status' => 'pending', 'last_error' => null]);
        SendPartnerWebhook::dispatch($delivery->id);

        return back()->with('status', 'Webhook queued for redelivery.');
    }

    private function merchants()
    {
        return Merchant::where('status', Merchant::APPROVED)->orderBy('business_name')->get(['id', 'business_name', 'merchant_code']);
    }

    private function validated(Request $request): array
    {
        $httpOk = app()->environment('local', 'testing');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(array_keys(ApiClient::SCOPES))],
            'allowed_ips' => ['nullable', 'string', 'max:2000', function ($attr, $value, $fail) {
                foreach ($this->ips($value) as $entry) {
                    [$ip, $mask] = array_pad(explode('/', $entry, 2), 2, null);
                    $bits = str_contains((string) $ip, ':') ? 128 : 32;
                    if (! filter_var($ip, FILTER_VALIDATE_IP) || ($mask !== null && (! ctype_digit($mask) || (int) $mask > $bits))) {
                        $fail("'{$entry}' is not a valid IP address or CIDR range.");
                    }
                }
            }],
            'rate_limit' => ['required', 'integer', 'min:1', 'max:6000'],
            'webhook_url' => ['nullable', 'url:'.($httpOk ? 'http,https' : 'https'), 'max:255'],
            'merchant_ids' => ['nullable', 'array'],
            'merchant_ids.*' => ['integer', 'exists:merchants,id'],
        ]);

        $data['allowed_ips'] = $this->ips($data['allowed_ips'] ?? '');

        return $data;
    }

    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'contact_email' => $data['contact_email'] ?? null,
            'scopes' => array_values($data['scopes']),
            'allowed_ips' => $data['allowed_ips'] ?: null,
            'rate_limit' => $data['rate_limit'],
            'webhook_url' => $data['webhook_url'] ?? null,
        ];
    }

    /** @return list<string> */
    private function ips(?string $text): array
    {
        return array_values(array_filter(preg_split('/[\s,]+/', trim((string) $text)) ?: []));
    }
}
