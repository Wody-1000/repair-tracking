<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends Model
{
    public const DRAFT = 'draft';
    public const SENT = 'sent';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';

    // status and decision fields are set in the controller only, never from a form
    protected $fillable = ['ticket_id', 'labor_cost', 'note', 'created_by'];

    protected $attributes = ['status' => self::DRAFT];

    protected function casts(): array
    {
        return ['labor_cost' => 'decimal:2', 'decided_at' => 'datetime', 'decided_by_customer' => 'boolean'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::DRAFT;
    }

    public function partsTotal(): float
    {
        return (float) $this->items->sum(fn (QuoteItem $i) => $i->subtotal());
    }

    public function total(): float
    {
        return $this->partsTotal() + (float) $this->labor_cost;
    }
}
