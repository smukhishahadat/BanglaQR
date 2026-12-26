<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Services\Analytics;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function index(Request $request, Analytics $analytics): View
    {
        [$period, $filters] = $this->resolve($request, $analytics);

        return view('admin.analytics.index', $analytics->build($period, $filters) + [
            'ranges' => Analytics::RANGES,
            'channelOptions' => config('bangla_qr.channels'),
            'categoryOptions' => config('bangla_qr.mcc'),
            'cityOptions' => Merchant::query()->whereNotNull('city')->distinct()->orderBy('city')->pluck('city'),
            'query' => $request->only(['range', 'from', 'to', 'channel', 'mcc', 'city']),
        ]);
    }

    /** The trend table behind the charts, bucketed the same way (day, week or month). */
    public function export(Request $request, Analytics $analytics): StreamedResponse
    {
        [$period, $filters] = $this->resolve($request, $analytics);
        $data = $analytics->build($period, $filters);

        return response()->streamDownload(function () use ($data, $period, $filters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Analytics', $period['label'], 'by '.$period['gran'], 'Channel: '.($filters['channel'] ?? 'all'), 'Category: '.($filters['mcc'] ?? 'all'), 'City: '.($filters['city'] ?? 'all')], ',', '"', '');
            fputcsv($out, ['Period', 'Payment volume (BDT)', 'Successful payments', 'Attempts', 'Success rate %', 'Gross MDR (BDT)', 'MDR returned on refunds (BDT)', 'Net revenue (BDT)', 'Previous period volume (BDT)'], ',', '"', '');
            foreach ($data['trend']['rows'] as $r) {
                fputcsv($out, [$r['label'], round($r['gpv'], 2), $r['ok'], $r['attempts'], $r['rate'], round($r['mdr'], 2), round($r['returned'], 2), $r['revenue'], round($r['prevGpv'], 2)], ',', '"', '');
            }
            fclose($out);
        }, 'analytics-'.$period['from']->format('Ymd').'-'.$period['to']->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    /** @return array{0:array,1:array} */
    private function resolve(Request $request, Analytics $analytics): array
    {
        $request->validate([
            'range' => ['nullable', Rule::in(array_keys(Analytics::RANGES))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        // Giving dates without a range means "custom".
        $range = $request->query('range') ?: ($request->filled('from') || $request->filled('to') ? 'custom' : '30d');

        return [
            $analytics->period($range, $request->query('from'), $request->query('to')),
            $analytics->filters($request->query('channel'), $request->query('mcc'), $request->query('city')),
        ];
    }
}
