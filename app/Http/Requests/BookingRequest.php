<?php

namespace App\Http\Requests;

use App\Actions\PlaceOrder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Booking form input. Business rules (phase, limits, seats) are checked in PlaceOrder.
 */
class BookingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $trimRows = fn ($rows) => is_array($rows)
            ? array_values(array_map(fn ($r) => is_array($r) ? array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r) : $r, $rows))
            : $rows;

        $this->merge([
            'tickets' => $trimRows($this->input('tickets', [])),
            'bus' => $trimRows($this->input('bus', [])),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'tickets' => ['array', 'max:'.PlaceOrder::MAX_TICKETS, 'required_without:bus'],
            'tickets.*' => ['array'],
            'tickets.*.category_id' => ['required', 'integer'],
            'tickets.*.first_name' => ['required', 'string', 'max:100'],
            'tickets.*.last_name' => ['required', 'string', 'max:100'],
            'tickets.*.email' => ['required', 'string', 'email', 'max:255'],
            'tickets.*.is_member' => ['required', 'boolean'],

            'bus' => ['array', 'max:'.PlaceOrder::MAX_BUS_ONLY],
            'bus.*' => ['array'],
            'bus.*.first_name' => ['required', 'string', 'max:100'],
            'bus.*.last_name' => ['required', 'string', 'max:100'],
            'bus.*.is_member' => ['required', 'boolean'],

            'contact_email' => ['nullable', 'string', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\/\s-]+$/'],
            'consent' => ['accepted'],
            'keep_together' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tickets' => 'Tickets',
            'tickets.*.category_id' => 'Kategorie',
            'tickets.*.first_name' => 'Vorname',
            'tickets.*.last_name' => 'Nachname',
            'tickets.*.email' => 'E-Mail für das digitale Ticket',
            'tickets.*.is_member' => 'Mitglied',
            'bus.*.first_name' => 'Vorname',
            'bus.*.last_name' => 'Nachname',
            'bus.*.is_member' => 'Mitglied',
            'contact_email' => 'E-Mail',
            'contact_phone' => 'Telefon',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tickets.required_without' => 'Bitte füge mindestens ein Ticket oder einen Busplatz hinzu.',
            'consent.accepted' => 'Bitte bestätige die Einwilligung der Ticketinhaber und die Verbindlichkeit der Buchung.',
            'contact_phone.regex' => 'Die Telefonnummer darf nur Ziffern, Leerzeichen und + ( ) / - enthalten.',
        ];
    }

    /**
     * @return list<array{category_id: int, first_name: string, last_name: string, email: string, is_member: bool}>
     */
    public function tickets(): array
    {
        return array_map(fn (array $t) => [
            'category_id' => (int) $t['category_id'],
            'first_name' => $t['first_name'],
            'last_name' => $t['last_name'],
            'email' => mb_strtolower($t['email']),
            'is_member' => filter_var($t['is_member'], FILTER_VALIDATE_BOOLEAN),
        ], $this->validated('tickets', []));
    }

    /**
     * @return list<array{first_name: string, last_name: string, is_member: bool}>
     */
    public function busOnly(): array
    {
        return array_map(fn (array $b) => [
            'first_name' => $b['first_name'],
            'last_name' => $b['last_name'],
            'is_member' => filter_var($b['is_member'], FILTER_VALIDATE_BOOLEAN),
        ], $this->validated('bus', []));
    }
}
