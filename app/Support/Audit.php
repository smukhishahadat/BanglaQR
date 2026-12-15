<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Audit
{
    /** Records who did what. Never throws: an audit problem must not undo or block the action itself. */
    public static function log(string $action, string $summary, ?Model $subject = null, array $meta = []): void
    {
        try {
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'summary' => Str::limit($summary, 250, '…'),
                'meta' => $meta ?: null,
                'ip' => app()->runningInConsole() ? null : request()->ip(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
