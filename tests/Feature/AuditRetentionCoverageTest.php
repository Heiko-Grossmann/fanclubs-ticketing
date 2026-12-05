<?php

use App\Console\Commands\ApplyRetention;
use App\Models\AuditLog;
use App\Support\AuditLabels;
use Symfony\Component\Finder\Finder;

/**
 * Every change log action must be classified for the deletion concept: either its details
 * are removed after 90 days (PERSONAL_AUDIT_PREFIXES) or it is known to hold no personal data.
 */
function auditActionsInCode(): array
{
    $actions = [];
    $dynamic = [];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        preg_match_all('/Audit::log\(\s*([^,]+),/', $file->getContents(), $calls);

        foreach ($calls[1] as $firstArgument) {
            preg_match_all('/[\'"]([a-z_]+\.[a-z_{}$]*)[\'"]/', $firstArgument, $literals);
            if ($literals[1] === []) {
                $dynamic[] = $file->getRelativePathname().': '.trim($firstArgument);
            }
            foreach ($literals[1] as $action) {
                $actions[] = $action;
            }
        }
    }

    return [array_values(array_unique($actions)), $dynamic];
}

function isPersonalAuditAction(string $action): bool
{
    return collect(ApplyRetention::PERSONAL_AUDIT_PREFIXES)->contains(fn ($prefix) => str_starts_with($action, $prefix));
}

it('classifies every audit action as personal or non-personal', function () {
    [$actions] = auditActionsInCode();

    expect(count($actions))->toBeGreaterThan(30);

    $unclassified = array_values(array_filter($actions, fn ($action) => ! isPersonalAuditAction($action)
        && ! in_array($action, ApplyRetention::NON_PERSONAL_AUDIT_ACTIONS, true)));

    expect($unclassified)->toBe([], 'Neue Audit-Aktion in ApplyRetention einordnen: '.implode(', ', $unclassified));
});

it('knows every audit call with a computed action name', function () {
    [, $dynamic] = auditActionsInCode();

    // The action is passed in from literal 'order.*' names (ProcessOrders::transition()).
    expect($dynamic)->toBe(['Actions/ProcessOrders.php: $auditAction']);
});

it('does not list an action as both personal and non-personal', function () {
    $both = array_filter(ApplyRetention::NON_PERSONAL_AUDIT_ACTIONS, fn ($action) => isPersonalAuditAction($action));

    expect($both)->toBe([]);
});

it('has a plain German label for every audit action', function () {
    [$actions] = auditActionsInCode();

    // "order_item.{$action}" in Admin\OrderController::updateItem(): status actions only
    $actions = collect($actions)
        ->flatMap(fn (string $a) => str_contains($a, '{') ? ['order_item.allocate', 'order_item.waitlist', 'order_item.reject', 'order_item.confirm_return', 'order_item.decline_return'] : [$a])
        // ProcessOrders::transition() receives its action as a literal elsewhere in the same file
        ->unique()->values();

    $missing = $actions->reject(fn (string $a) => array_key_exists($a, AuditLabels::LABELS))->values()->all();

    expect($missing)->toBe([], 'Klartext in App\Support\AuditLabels ergänzen: '.implode(', ', $missing));
});

it('describes entries with label and detail', function () {
    $entry = new AuditLog(['action' => 'support.session_started', 'data' => ['reason' => 'Frage zur Zahlung']]);
    expect(AuditLabels::describe($entry))->toBe('Support-Sitzung gestartet: Frage zur Zahlung');

    $entry = new AuditLog(['action' => 'membership.updated', 'data' => ['is_treasurer' => ['from' => false, 'to' => true]]]);
    expect(AuditLabels::describe($entry))->toBe('Mitgliedschaft geändert: Kassenwart nein → ja');

    expect(AuditLabels::describe(new AuditLog(['action' => 'support.session_ended', 'data' => []])))->toBe('Support-Sitzung beendet');

    // stored keys and enum values appear as plain text
    $entry = new AuditLog(['action' => 'fanclub.updated', 'data' => ['color_scheme' => ['from' => 'red-white', 'to' => 'blue-white']]]);
    expect(AuditLabels::describe($entry))->toBe('Fanclub geändert: Farbschema Rot-Weiß → Blau-Weiß');

    $entry = new AuditLog(['action' => 'membership.updated', 'data' => [
        'role' => ['from' => 'member', 'to' => 'admin'], 'advance_access' => ['from' => 'none', 'to' => 'vip'],
    ]]);
    expect(AuditLabels::describe($entry))->not->toContain('member →')->not->toContain('vip')
        ->toContain('Rolle ')->toContain('Vorabbuchung ');

    $entry = new AuditLog(['action' => 'settings.updated', 'data' => [
        'color_scheme' => ['from' => 'red-white', 'to' => 'black-yellow'],
        'non_member_surcharge_cents' => ['from' => 500, 'to' => 700],
        'legal' => ['from' => null, 'to' => ['name' => 'X']],
    ]]);
    expect(AuditLabels::describe($entry))->toBe('Einstellungen geändert: Farbschema Rot-Weiß → Schwarz-Gelb, Aufpreis Nichtmitglieder 5,00 € → 7,00 €, Angaben für den Datenschutz geändert');
});
