<?php

namespace App\Support;

use App\Models\AuditLog;

/**
 * Plain German texts for change log entries, used by every log view.
 * Every action written via Audit::log() needs a label (enforced by AuditLabelsTest).
 */
final class AuditLabels
{
    public const LABELS = [
        // fanclub (platform)
        'fanclub.created' => 'Fanclub angelegt',
        'fanclub.approved' => 'Zugangsanfrage freigeschaltet',
        'fanclub.request_rejected' => 'Zugangsanfrage abgelehnt',
        'fanclub.request_expired' => 'Zugangsanfrage nach Frist gelöscht',
        'fanclub.updated' => 'Fanclub geändert',
        'fanclub.activated' => 'Fanclub aktiviert',
        'fanclub.suspended' => 'Fanclub gesperrt',
        'fanclub_admin.added' => 'Fanclub-Admin hinzugefügt',
        'fanclub_admin.removed' => 'Fanclub-Admin entfernt',
        'platform.fanclub_deleted' => 'Fanclub gelöscht',
        'platform_admin.granted' => 'Plattform-Admin eingerichtet',
        'platform_support.granted' => 'Support-Zugang angelegt',
        'platform_support.revoked' => 'Support-Zugang entfernt',
        'support.session_started' => 'Support-Sitzung gestartet',
        'support.session_ended' => 'Support-Sitzung beendet',
        'two_factor.enabled' => 'Zwei-Faktor-Anmeldung eingerichtet',
        'two_factor.reset' => 'Zwei-Faktor-Anmeldung zurückgesetzt',
        // fanclub admin
        'settings.updated' => 'Einstellungen geändert',
        'membership.approved' => 'Registrierung freigegeben',
        'membership.updated' => 'Mitgliedschaft geändert',
        'member_list.added' => 'Eintrag in der Mitgliederliste ergänzt',
        'member_list.imported' => 'Mitgliederliste importiert',
        'member_list.removed' => 'Eintrag aus der Mitgliederliste entfernt',
        'member_list.welcomed' => 'Begrüßungsmails verschickt',
        // trips
        'trip.created' => 'Fahrt angelegt',
        'trip.updated' => 'Fahrt geändert',
        'trip.deleted' => 'Fahrt gelöscht',
        'trip.opened_for_non_members' => 'Für Nichtmitglieder freigegeben',
        'trip.exported' => 'Export',
        'trip.anonymized' => 'Ticketdaten anonymisiert',
        // orders
        'order.validated' => 'Als gültig markiert',
        'order.payment_requested' => 'Zahlungsaufforderung gesendet',
        'order.paid' => 'Zahlung eingegangen',
        'order.payment_reverted' => 'Zahlungseingang zurückgenommen',
        'order.assigned' => 'Tickets zugewiesen',
        'order.message_sent' => 'Nachricht gesendet',
        'order.declined' => 'Absage gesendet',
        'order.waitlist_promoted' => 'Von der Warteliste nachgerückt',
        'order_item.allocate' => 'Zugeteilt',
        'order_item.waitlist' => 'Auf die Warteliste gesetzt',
        'order_item.reject' => 'Abgelehnt',
        'order_item.confirm_return' => 'Abgabe bestätigt',
        'order_item.decline_return' => 'Abgabe abgelehnt',
        'order_item.group_dissolved' => 'Gruppe aufgelöst',
        'order_item.member_changed' => 'Mitglied ja/nein korrigiert',
        'order_item.email_changed' => 'Ticket-E-Mail geändert',
        'order_item.return_requested' => 'Abgabe beantragt',
        'order_item.withdrawn' => 'Anfrage zurückgezogen',
    ];

    /** Field names in "from → to" details. */
    private const FIELDS = [
        'name' => 'Name', 'slug' => 'Adresse', 'plan' => 'Tarif', 'contract_ends_at' => 'Vertragsende',
        'color_scheme' => 'Farbschema', 'status' => 'Status', 'role' => 'Rolle', 'is_treasurer' => 'Kassenwart',
        'advance_access' => 'Vorabbuchung', 'is_club_member' => 'Mitglied',
    ];

    public static function label(string $action): string
    {
        return self::LABELS[$action] ?? $action;
    }

    /**
     * Label plus the most useful detail, e.g. "Support-Sitzung gestartet: Frage zur Zahlung".
     */
    public static function describe(AuditLog $entry): string
    {
        $detail = self::detail($entry);

        return $detail === null ? self::label($entry->action) : self::label($entry->action).': '.$detail;
    }

    /** The most useful detail of an entry (reason, e-mail, reference or changed fields), if any. */
    public static function detail(AuditLog $entry): ?string
    {
        $data = $entry->data ?? [];

        $detail = match (true) {
            isset($data['reason']) && is_string($data['reason']) => $data['reason'],
            isset($data['email']) && is_string($data['email']) => $data['email'],
            isset($data['reference']) && is_string($data['reference']) => $data['reference'],
            in_array($entry->action, ['fanclub.updated', 'membership.updated', 'membership.approved'], true) => self::changes($data),
            default => null,
        };

        return $detail === '' ? null : $detail;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function changes(array $data): string
    {
        return collect($data)
            ->filter(fn ($change) => is_array($change) && array_key_exists('to', $change))
            ->map(fn (array $c, string $field) => (self::FIELDS[$field] ?? $field).' '.self::plain($c['from'] ?? null).' → '.self::plain($c['to']))
            ->implode(', ');
    }

    private static function plain(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '–',
            $value === true => 'ja',
            $value === false => 'nein',
            default => (string) $value,
        };
    }
}
