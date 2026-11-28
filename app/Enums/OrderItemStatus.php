<?php

namespace App\Enums;

/**
 * Lifecycle of a single ticket or bus seat.
 *
 * booked / requested → (admin: allocated, waitlisted, rejected) → payment_pending → paid → assigned;
 * return_requested → returned (admin confirms); requested/waitlisted → withdrawn (member).
 */
enum OrderItemStatus: string
{
    case Booked = 'booked';
    case Requested = 'requested';
    case Allocated = 'allocated';
    case Waitlisted = 'waitlisted';
    case Rejected = 'rejected';
    case PaymentPending = 'payment_pending';
    case Paid = 'paid';
    case Assigned = 'assigned';
    case ReturnRequested = 'return_requested';
    case Returned = 'returned';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Booked => 'Gebucht',
            self::Requested => 'Wunsch eingereicht',
            self::Allocated => 'Zugeteilt',
            self::Waitlisted => 'Warteliste',
            self::Rejected => 'Abgelehnt',
            self::PaymentPending => 'Zahlung offen',
            self::Paid => 'Bezahlt',
            self::Assigned => 'Ticket zugewiesen',
            self::ReturnRequested => 'Abgabe beantragt',
            self::Returned => 'Abgegeben',
            self::Withdrawn => 'Zurückgezogen',
        };
    }

    /** Tailwind classes for the status chip. */
    public function chipClass(): string
    {
        return match ($this) {
            self::Allocated, self::Paid => 'bg-green-50 text-green-800',
            self::Assigned => 'bg-brand text-white',
            self::PaymentPending => 'bg-accent/15 text-accent',
            self::Waitlisted, self::ReturnRequested => 'bg-amber-50 text-amber-900',
            self::Rejected, self::Returned, self::Withdrawn => 'bg-red-50 text-red-800',
            default => '',
        };
    }

    /**
     * Statuses that occupy a seat of the quota (or a bus-only seat).
     *
     * @return list<self>
     */
    public static function holdingSeat(): array
    {
        return [self::Booked, self::Allocated, self::PaymentPending, self::Paid, self::Assigned, self::ReturnRequested];
    }

    /**
     * Statuses that count towards the per-member limits (everything still open or held).
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [...self::holdingSeat(), self::Requested, self::Waitlisted];
    }

    public function holdsSeat(): bool
    {
        return in_array($this, self::holdingSeat(), true);
    }

    public function isActive(): bool
    {
        return in_array($this, self::active(), true);
    }

    /** Member may withdraw it immediately (nothing allocated, nothing paid). */
    public function canBeWithdrawn(): bool
    {
        return in_array($this, [self::Requested, self::Waitlisted], true);
    }

    /** Member may ask the admin to take it back. */
    public function canRequestReturn(): bool
    {
        return in_array($this, [self::Booked, self::Allocated, self::PaymentPending, self::Paid], true);
    }

    /** Ticket e-mail can be changed until the ticket is assigned. */
    public function allowsEmailChange(): bool
    {
        return in_array($this, [self::Booked, self::Requested, self::Allocated, self::Waitlisted, self::PaymentPending, self::Paid], true);
    }
}
