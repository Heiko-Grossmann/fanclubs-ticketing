<?php

namespace App\Models;

use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Tenancy\BelongsToFanclub;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One ticket (incl. bus seat) or bus-only seat of an order.
 */
#[Fillable([
    'fanclub_id', 'order_id', 'trip_id', 'trip_category_id', 'type',
    'first_name', 'last_name', 'email', 'is_member', 'price_cents', 'surcharge_cents',
    'status', 'status_before_return', 'payment_request_id', 'email_changed_at', 'waitlist_group',
])]
class OrderItem extends Model
{
    use BelongsToFanclub;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => OrderItemType::class,
            'status' => OrderItemStatus::class,
            'status_before_return' => OrderItemStatus::class,
            'is_member' => 'boolean',
            'price_cents' => 'integer', // incl. surcharge_cents
            'surcharge_cents' => 'integer',
            'email_changed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TripCategory::class, 'trip_category_id');
    }

    public function scopeHoldingSeat(Builder $query): void
    {
        $query->whereIn('status', OrderItemStatus::holdingSeat());
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function description(): string
    {
        return $this->type === OrderItemType::BusOnly
            ? 'Busplatz ohne Ticket'
            : ($this->category?->name ?? 'Ticket').' + Bus';
    }
}
