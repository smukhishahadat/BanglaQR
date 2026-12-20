<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TerminalRequest extends Model
{
    public const STATUSES = ['requested', 'approved', 'dispatched', 'delivered', 'rejected'];

    protected $fillable = ['reference', 'merchant_id', 'requested_by', 'type', 'quantity', 'notes', 'status', 'handled_by', 'handled_at', 'response_note'];

    protected function casts(): array
    {
        return ['handled_at' => 'datetime'];
    }

    public function merchant(): BelongsTo
    {
        return $this->belongsTo(Merchant::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function typeLabel(): string
    {
        return config('bangla_qr.terminal_types')[$this->type] ?? $this->type;
    }
}
