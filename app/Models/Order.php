<?php

namespace App\Models;

use App\Enums\OrderItemStatus;
use App\Enums\OrderItemType;
use App\Enums\OrderReviewStatus;
use App\Tenancy\BelongsToFanclub;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A member's order for one trip. Read-only after submission; members can only add items,
 * change ticket e-mails and give items back (no cancellation).
 */
#[Fillable([
    'fanclub_id', 'trip_id', 'user_id', 'year', 'sequence', 'number',
    'contact_email', 'contact_phone', 'review_status', 'reviewed_at', 'reviewed_by', 'consent_at',
])]
class Order extends Model
{
    use BelongsToFanclub;

    protected $attributes = [
        'review_status' => 'pending',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'review_status' => OrderReviewStatus::class,
            'reviewed_at' => 'datetime',
            'consent_at' => 'datetime',
            'year' => 'integer',
            'sequence' => 'integer',
        ];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function paymentRequests(): HasMany
    {
        return $this->hasMany(PaymentRequest::class)->orderBy('id');
    }

    public function activeTicketCount(): int
    {
        return $this->items->filter(fn (OrderItem $i) => $i->type === OrderItemType::Ticket && $i->status->isActive())->count();
    }

    public function activeBusOnlyCount(): int
    {
        return $this->items->filter(fn (OrderItem $i) => $i->type === OrderItemType::BusOnly && $i->status->isActive())->count();
    }

    /**
     * Sum of all items that are still held or open (what the member would pay).
     */
    public function openTotalCents(): int
    {
        return (int) $this->items->filter(fn (OrderItem $i) => $i->status->isActive())->sum('price_cents');
    }

    public static function formatNumber(int $year, int $sequence): string
    {
        return sprintf('%d-%04d', $year, $sequence);
    }

    /**
     * Payment state over all payment requests: null (none sent), "open", "partial" or "paid".
     */
    public function paymentState(): ?string
    {
        $requests = $this->paymentRequests;
        if ($requests->isEmpty()) {
            return null;
        }
        $paid = $requests->filter->isPaid()->count();

        return match (true) {
            $paid === 0 => 'open',
            $paid === $requests->count() => 'paid',
            default => 'partial',
        };
    }

    public function hasItemWithStatus(OrderItemStatus ...$statuses): bool
    {
        return $this->items->contains(fn (OrderItem $i) => in_array($i->status, $statuses, true));
    }
}
