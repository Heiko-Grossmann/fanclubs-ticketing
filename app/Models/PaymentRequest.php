<?php

namespace App\Models;

use App\Tenancy\BelongsToFanclub;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Payment request sent to the member for the items it covers. Money goes directly to the fanclub's account.
 */
#[Fillable(['fanclub_id', 'order_id', 'reference', 'amount_cents', 'due_on', 'sent_at', 'paid_at', 'created_by'])]
class PaymentRequest extends Model
{
    use BelongsToFanclub;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'due_on' => 'date',
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }
}
