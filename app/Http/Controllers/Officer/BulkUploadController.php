<?php

namespace App\Http\Controllers\Officer;

use App\Models\Merchant;
use App\Models\OfficerProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Bulk upload of applications from a CSV. Each row becomes a draft with a login for the merchant.
 * Passwords are generated and shown once on the result page; they are not stored anywhere readable.
 */
class BulkUploadController extends OfficerController
{
    private const COLUMNS = ['business_name', 'mcc', 'owner_name', 'phone', 'email', 'address', 'city'];
    private const MAX_ROWS = 200;

    public function create(): View
    {
        return view('officer.bulk.index', ['max' => self::MAX_ROWS, 'columns' => self::COLUMNS]);
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, self::COLUMNS, ',', '"', '');
            fputcsv($out, ['Khulna Sweets', '5812', 'Abdul Karim', '01711000000', 'karim@example.com', 'Road 4, Khulna', 'Khulna'], ',', '"', '');
            fclose($out);
        }, 'bulk-applications-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:512']]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = array_map(fn ($h) => Str::snake(trim((string) $h)), fgetcsv($handle, 0, ',', '"', '') ?: []);

        if (array_diff(['business_name', 'mcc', 'owner_name', 'phone', 'email'], $header)) {
            return back()->withErrors(['file' => 'The first row must have the columns: '.implode(', ', self::COLUMNS).'.']);
        }

        $by = $request->user();
        $city = OfficerProfile::for($by)->city;
        $created = [];
        $skipped = [];
        $line = 1;

        while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $line++;
            if ($row === [null] || count(array_filter($row, fn ($v) => $v !== null && $v !== '')) === 0) {
                continue;
            }
            if (count($created) + count($skipped) >= self::MAX_ROWS) {
                $skipped[] = ['line' => $line, 'name' => '', 'reason' => 'Over the limit of '.self::MAX_ROWS.' rows per upload.'];
                break;
            }

            $d = array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null));
            $v = Validator::make($d, [
                'business_name' => ['required', 'string', 'max:120'],
                'mcc' => ['required', Rule::in(array_keys(config('bangla_qr.mcc')))],
                'owner_name' => ['required', 'string', 'max:100'],
                'phone' => ['required', 'regex:/^[0-9+][0-9 \-]{7,18}$/'],
                'email' => ['required', 'email', 'max:150', 'not_regex:/@pending\.invalid$/i', 'unique:users,email'],
                'address' => ['nullable', 'string', 'max:255'],
                'city' => ['nullable', 'string', 'max:60'],
            ]);

            if ($v->fails()) {
                $skipped[] = ['line' => $line, 'name' => $d['business_name'] ?? '', 'reason' => $v->errors()->first()];

                continue;
            }

            $password = Str::password(12, symbols: false);
            $merchant = DB::transaction(function () use ($d, $password, $by, $city) {
                $user = User::create(['name' => $d['owner_name'], 'email' => $d['email'], 'phone' => $d['phone'], 'password' => $password, 'role' => User::MERCHANT]);
                $m = $user->merchant()->create([
                    'business_name' => $d['business_name'], 'business_type' => config('bangla_qr.mcc')[$d['mcc']], 'mcc' => $d['mcc'],
                    'phone' => $d['phone'], 'address' => $d['address'] ?? null, 'city' => $d['city'] ?: $city,
                    'status' => Merchant::DRAFT, 'channel' => 'dashboard', 'onboarded_by' => $by->id,
                    'proposed_mdr' => config('bangla_qr.default_mdr'), 'mdr_percent' => config('bangla_qr.default_mdr'),
                ]);
                $m->logEvent('onboarded', "Bulk upload by {$by->name}", $by);

                return $m;
            });

            $created[] = ['id' => $merchant->id, 'app' => $merchant->applicationNo(), 'name' => $d['business_name'], 'email' => $d['email'], 'password' => $password];
        }
        fclose($handle);

        return redirect()->route('officer.applications.bulk')->with('bulk_result', ['created' => $created, 'skipped' => $skipped]);
    }
}
