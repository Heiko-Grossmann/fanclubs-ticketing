@php
    use App\Enums\AllocationMode;
    use App\Enums\MemberMatch;
    use App\Enums\OrderItemStatus;
    use App\Enums\OrderItemType;
    use App\Enums\OrderReviewStatus;
    use App\Support\Money;
    /** @var \App\Models\Trip $trip */
    /** @var \App\Support\TripOccupancy $occupancy */
    $isRequestMode = $trip->allocation_mode === AllocationMode::Request;
    $actionButton = fn (string $action, string $label, string $class = 'btn btn-sm', ?string $confirm = null) => ['action' => $action, 'label' => $label, 'class' => $class, 'confirm' => $confirm];
    $filterUrl = fn (array $f) => route('fanclub.admin.trips.orders', ['trip' => $trip, ...$f]);
    $hasFilter = collect($filters)->filter(fn ($v) => $v !== '')->isNotEmpty();
    $logLabels = [
        'trip.created' => 'Fahrt angelegt', 'trip.updated' => 'Fahrt geändert', 'trip.opened_for_non_members' => 'Für Nichtmitglieder freigegeben',
        'trip.exported' => 'Export', 'order.validated' => 'Als gültig markiert', 'order.payment_requested' => 'Zahlungsaufforderung',
        'order.paid' => 'Bezahlt', 'order.assigned' => 'Zugewiesen', 'order.message_sent' => 'Nachricht gesendet', 'order.declined' => 'Absage gesendet',
        'order_item.allocate' => 'Zugeteilt', 'order_item.waitlist' => 'Warteliste', 'order_item.reject' => 'Abgelehnt', 'order_item.group_dissolved' => 'Gruppe aufgelöst',
        'order_item.confirm_return' => 'Abgabe bestätigt', 'order_item.decline_return' => 'Abgabe abgelehnt',
        'order_item.email_changed' => 'Ticket-E-Mail geändert', 'order_item.return_requested' => 'Abgabe beantragt',
        'order_item.withdrawn' => 'Anfrage zurückgezogen',
    ];
@endphp
<x-layouts.app :title="'Bestellungen · '.$trip->opponent">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-4xl">Bestellungen · {{ $trip->opponent }}</h1>
            <p class="mt-1 text-sm text-zinc-600">
                {{ $trip->match_date->isoFormat('dd, DD.MM.YYYY') }} · {{ $trip->allocationLabel() }}
                · <span class="chip">{{ $trip->phase()->label() }}</span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('fanclub.admin.trips.edit', ['trip' => $trip]) }}" class="text-sm underline">Fahrt bearbeiten</a>
            <a href="{{ route('fanclub.admin.trips.index') }}" class="text-sm underline">Alle Fahrten</a>
        </div>
    </div>

    @error('item')
        <p class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">{{ $message }}</p>
    @enderror
    @if ($errors->hasAny(['orders', 'action', 'due_on', 'subject', 'body']))
        <div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-800" role="alert">
            @foreach (['orders', 'action', 'due_on', 'subject', 'body'] as $key)
                @error($key) <p>{{ $message }}</p> @enderror
            @endforeach
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="card">
            <h2 class="text-2xl">Belegung</h2>
            <div class="mt-3 grid gap-2 text-sm">
                @foreach ($trip->categories as $category)
                    @php
                        $held = $occupancy->held($category);
                        $share = $category->quantity > 0 ? min(100, round($held / $category->quantity * 100)) : 0;
                    @endphp
                    <div class="grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,16rem)] sm:items-center">
                        <b>{{ $category->name }}</b>
                        <div class="h-4 overflow-hidden rounded bg-chalk" role="img" aria-label="{{ $held }} von {{ $category->quantity }} vergeben">
                            <div class="h-full bg-brand" style="width: {{ $share }}%"></div>
                        </div>
                        <span class="text-zinc-600">
                            {{ $held }} / {{ $category->quantity }} vergeben · {{ $occupancy->free($category) }} frei
                            @if ($occupancy->requested($category)) · {{ $occupancy->requested($category) }} Anfragen offen @endif
                            @if ($occupancy->waitlisted($category)) · {{ $occupancy->waitlisted($category) }} Warteliste @endif
                        </span>
                    </div>
                @endforeach
                <div class="grid gap-2 sm:grid-cols-[10rem_minmax(0,1fr)_minmax(0,16rem)] sm:items-center">
                    <b>Nur Bus</b>
                    @php $busShare = $trip->busOnlySeats() > 0 ? min(100, round($occupancy->heldBusOnly() / $trip->busOnlySeats() * 100)) : 0; @endphp
                    <div class="h-4 overflow-hidden rounded bg-chalk"><div class="h-full bg-zinc-500" style="width: {{ $busShare }}%"></div></div>
                    <span class="text-zinc-600">{{ $occupancy->heldBusOnly() }} / {{ $trip->busOnlySeats() }} vergeben · Bus gesamt {{ $trip->bus_seats }}</span>
                </div>
            </div>
        </section>

        <section class="card grid content-start gap-3 text-sm">
            <h2 class="text-2xl">Offen</h2>
            <a class="flex justify-between gap-3 underline-offset-2 hover:underline" href="{{ $filterUrl(['review' => 'pending']) }}"><span>Zu prüfen</span><b>{{ $counts['pendingReview'] }}</b></a>
            <a class="flex justify-between gap-3 underline-offset-2 hover:underline" href="{{ $filterUrl(['status' => 'payment_pending']) }}"><span>Zahlung offen</span><b>{{ $counts['paymentPending'] }}</b></a>
            <a class="flex justify-between gap-3 underline-offset-2 hover:underline" href="{{ $filterUrl(['status' => 'return_requested']) }}"><span>Abgabe beantragt</span><b>{{ $counts['returns'] }}</b></a>
            <div class="mt-2 grid gap-2 border-t border-zinc-200 pt-3">
                <b>Exporte (CSV für Excel)</b>
                <a class="btn btn-sm" href="{{ route('fanclub.admin.trips.export', ['trip' => $trip, 'type' => 'verein']) }}">Liste für den Verein (bezahlt)</a>
                <a class="btn btn-sm" href="{{ route('fanclub.admin.trips.export', ['trip' => $trip, 'type' => 'verein', 'alle' => 1]) }}">Liste für den Verein (alle Plätze)</a>
                <a class="btn btn-sm" href="{{ route('fanclub.admin.trips.export', ['trip' => $trip, 'type' => 'bus']) }}">Busliste</a>
            </div>
        </section>
    </div>

    @unless ($bank)
        <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Für Zahlungsaufforderungen fehlt die Bankverbindung des Fanclubs.
            <a class="underline" href="{{ route('fanclub.admin.settings.edit') }}">In den Einstellungen hinterlegen</a>
        </p>
    @endunless
    @unless ($hasMemberList)
        <p class="mt-4 rounded-lg border border-zinc-200 bg-chalk px-4 py-3 text-sm">
            Keine Mitgliederliste hinterlegt: Mitglieder-Tickets prüfst du manuell.
            <a class="underline" href="{{ route('fanclub.admin.member-list.index') }}">Mitgliederliste importieren</a>
        </p>
    @endunless

    <form method="GET" class="card mt-6 grid gap-3 sm:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto] sm:items-end" role="search">
        <label class="label">
            Suche
            <input type="search" name="q" value="{{ $filters['q'] }}" class="input" placeholder="Bestellnummer, Name, E-Mail">
        </label>
        <label class="label">
            Status
            <select name="status" class="input">
                <option value="">alle</option>
                @foreach (OrderItemStatus::cases() as $s)
                    <option value="{{ $s->value }}" @selected($filters['status'] === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </label>
        <label class="label">
            Prüfung
            <select name="review" class="input">
                <option value="">alle</option>
                <option value="pending" @selected($filters['review'] === 'pending')>zu prüfen</option>
                <option value="valid" @selected($filters['review'] === 'valid')>gültig</option>
            </select>
        </label>
        <label class="label">
            Mitgliederabgleich
            <select name="check" class="input" @disabled(! $hasMemberList)>
                <option value="">alle</option>
                <option value="problem" @selected($filters['check'] === 'problem')>ähnlich / kein Treffer</option>
            </select>
        </label>
        <div class="flex gap-2">
            <button type="submit" class="btn btn-dark">Filtern</button>
            @if ($hasFilter) <a href="{{ $filterUrl([]) }}" class="btn">Zurücksetzen</a> @endif
        </div>
    </form>

    @php
        $declineSubject = 'Leider keine Tickets: '.$trip->title();
        $declineBody = "Hallo,\n\nleider konnten wir dir für diese Fahrt keine (weiteren) Tickets zuteilen. Die Nachfrage war größer als das Kontingent.\n\nViele Grüße\n{$fanclub->name}";
    @endphp
    <div x-data="{
            action: @js(old('action', '')),
            subject: @js(old('subject', '')),
            body: @js(old('body', '')),
            declineSubject: @js($declineSubject),
            declineBody: @js($declineBody),
            // Prefill the decline text; switching back to a plain mail clears it if unchanged.
            setAction(a) {
                if (a === 'decline' && this.subject === '' && this.body === '') { this.subject = this.declineSubject; this.body = this.declineBody }
                if (a !== 'decline' && this.subject === this.declineSubject && this.body === this.declineBody) { this.subject = ''; this.body = '' }
            },
            count: 0,
            update() { this.count = document.querySelectorAll('input[form=bulk-form][name=\'orders[]\']:checked').length },
            toggleAll(on) { document.querySelectorAll('input[form=bulk-form][name=\'orders[]\']').forEach(c => c.checked = on); this.update() },
         }" x-init="update()" class="mt-6">

        <form id="bulk-form" method="POST" action="{{ route('fanclub.admin.trips.orders.bulk', ['trip' => $trip]) }}"
              class="card sticky top-0 z-10 grid gap-3 shadow-sm"
              @submit="if (count === 0) { $event.preventDefault(); alert('Bitte wähle mindestens eine Bestellung aus.') }">
            @csrf
            <div class="flex flex-wrap items-end gap-3">
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" class="size-5" @change="toggleAll($event.target.checked)" aria-label="Alle angezeigten Bestellungen auswählen">
                    Alle ({{ $orders->count() }} von {{ $totalOrders }})
                </label>
                <label class="label min-w-56 flex-1">
                    <span>Aktion für <span x-text="count"></span> ausgewählte</span>
                    <select name="action" class="input" x-model="action" @change="setAction(action)" required>
                        <option value="">Bitte wählen</option>
                        <option value="validate">Als gültig markieren</option>
                        <option value="request_payment" @disabled(! $bank)>Zahlungsaufforderung senden</option>
                        <option value="mark_paid">Als bezahlt markieren</option>
                        <option value="mark_assigned">Als zugewiesen markieren</option>
                        <option value="confirm_returns">Abgabe bestätigen</option>
                        <option value="decline">Absage senden (offene Anfragen und Warteliste)</option>
                        <option value="message">Mail an Besteller</option>
                    </select>
                </label>
                <label class="label" x-show="action === 'request_payment'" x-cloak>
                    Zahlbar bis
                    <input type="date" name="due_on" class="input" value="{{ old('due_on', $suggestedDueOn->toDateString()) }}"
                           min="{{ today()->toDateString() }}" max="{{ $trip->match_date->toDateString() }}">
                </label>
                <button type="submit" class="btn btn-primary">Ausführen</button>
            </div>
            <div class="grid gap-3" x-show="action === 'message' || action === 'decline'" x-cloak>
                <p class="text-sm text-zinc-600" x-show="action === 'decline'">
                    Alle offenen Anfragen und Tickets auf der Warteliste der ausgewählten Bestellungen werden abgelehnt.
                    Jeder Besteller bekommt diese Mail mit der Liste seiner betroffenen Tickets. Vorgemerkte, zugeteilte und bezahlte Tickets bleiben unverändert.
                </p>
                <label class="label">
                    Betreff
                    <input type="text" name="subject" class="input" maxlength="150" x-model="subject">
                </label>
                <label class="label">
                    Nachricht (geht an die Login-E-Mail der Besteller)
                    <textarea name="body" rows="6" class="input" maxlength="5000" x-model="body"></textarea>
                </label>
            </div>
            <p class="text-xs text-zinc-600" x-show="action === 'request_payment'" x-cloak>
                Nur für gültige Bestellungen; erfasst alle gebuchten bzw. zugeteilten Plätze ohne bisherige Zahlungsaufforderung.
                Verwendungszweck ist die Bestellnummer, bei Nachbuchungen mit Zusatz „-2“, „-3“ …
            </p>
        </form>

        <p class="mt-6 text-sm text-zinc-600">{{ $orders->count() }} von {{ $totalOrders }} {{ $totalOrders === 1 ? 'Bestellung' : 'Bestellungen' }}</p>

        @forelse ($orders as $order)
            @php
                $orderMatches = $order->items->map(fn ($i) => $matches[$i->id]['result'] ?? null)->filter();
                $worst = $orderMatches->sortBy(fn (MemberMatch $m) => $m->rank())->first();
            @endphp
            <article class="card mt-3">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <label class="flex items-start gap-3">
                        <input type="checkbox" name="orders[]" value="{{ $order->id }}" form="bulk-form" class="mt-1 size-5" @change="update()"
                               aria-label="Bestellung {{ $order->number }} auswählen">
                        <span>
                            <b>{{ $order->number }}</b> · {{ $order->user?->full_name ?? 'Konto gelöscht' }}
                            <span class="block text-sm break-all text-zinc-600">
                                {{ $order->created_at->isoFormat('dd DD.MM. HH:mm') }}
                                @if ($order->user) · {{ $order->user->email }} @endif
                                @if ($order->contact_email) · Kontakt {{ $order->contact_email }} @endif
                                @if ($order->contact_phone) · {{ $order->contact_phone }} @endif
                            </span>
                        </span>
                    </label>
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($worst)
                            <span class="chip {{ $worst->chipClass() }}" title="Mitgliederabgleich der Mitglieder-Tickets">Abgleich: {{ $worst->label() }}</span>
                        @endif
                        @if ($order->review_status === OrderReviewStatus::Valid)
                            <span class="chip bg-green-50 text-green-800" title="{{ $order->reviewer?->full_name }} · {{ $order->reviewed_at?->isoFormat('DD.MM. HH:mm') }}">Gültig</span>
                        @else
                            <span class="chip bg-amber-50 text-amber-900">Zu prüfen</span>
                            <form method="POST" action="{{ route('fanclub.admin.trips.orders.bulk', ['trip' => $trip]) }}">
                                @csrf
                                <input type="hidden" name="action" value="validate">
                                <input type="hidden" name="orders[]" value="{{ $order->id }}">
                                <button type="submit" class="btn btn-dark btn-sm">Als gültig markieren</button>
                            </form>
                        @endif
                        <b class="tabular-nums">{{ Money::format($order->openTotalCents()) }}</b>
                    </div>
                </div>

                <div class="mt-3 divide-y divide-zinc-200">
                    @foreach ($order->items as $item)
                        @php
                            $actions = [];
                            $groupSize = $item->waitlist_group && $item->status === OrderItemStatus::Waitlisted
                                ? $order->items->where('waitlist_group', $item->waitlist_group)->where('status', OrderItemStatus::Waitlisted)->count()
                                : 0;
                            if (in_array($item->status, [OrderItemStatus::Requested, OrderItemStatus::Waitlisted], true)) {
                                $actions[] = $groupSize > 1
                                    ? $actionButton('allocate', "Gruppe nachrücken ({$groupSize})", 'btn btn-dark btn-sm')
                                    : $actionButton('allocate', $isRequestMode ? 'Zuteilen' : 'Nachrücken', 'btn btn-dark btn-sm');
                                if ($item->status === OrderItemStatus::Requested) {
                                    $actions[] = $actionButton('waitlist', 'Warteliste');
                                }
                                $actions[] = $actionButton('reject', 'Ablehnen');
                                if ($groupSize > 1) {
                                    $actions[] = $actionButton('dissolve_group', 'Gruppe auflösen', 'cursor-pointer text-xs underline',
                                        "Der Besteller wollte diese {$groupSize} Tickets nur zusammen. Gruppe nur nach Rücksprache auflösen – danach lassen sich die Tickets einzeln zuteilen. Auflösen?");
                                }
                            }
                            if ($item->status === OrderItemStatus::ReturnRequested) {
                                $actions[] = $actionButton('confirm_return', 'Abgabe bestätigen', 'btn btn-dark btn-sm');
                                $actions[] = $actionButton('decline_return', 'Abgabe ablehnen');
                            }
                            // Correct the member check; changes the price (surcharge) until a payment request covers the item.
                            if ($item->status->isActive() && $item->payment_request_id === null) {
                                $actions[] = $item->is_member
                                    ? $actionButton('set_non_member', 'Ist Nichtmitglied', 'cursor-pointer text-xs underline')
                                    : $actionButton('set_member', 'Ist Mitglied', 'cursor-pointer text-xs underline');
                            }
                            $match = $matches[$item->id] ?? null;
                        @endphp
                        <div class="grid gap-2 py-2 text-sm md:grid-cols-[minmax(0,1.3fr)_minmax(0,0.9fr)_minmax(0,1.4fr)_auto_auto] md:items-center">
                            <div>
                                <b>{{ $item->fullName() }}</b>
                                @unless ($item->is_member) <span class="chip">Nichtmitglied</span> @endunless
                                @if ($match)
                                    <span class="chip {{ $match['result']->chipClass() }}">{{ $match['result']->label() }}</span>
                                    @if ($match['suggestion']) <span class="block text-xs text-zinc-600">Liste: {{ $match['suggestion'] }}</span> @endif
                                @endif
                            </div>
                            <div>{{ $item->type === OrderItemType::BusOnly ? 'Nur Bus' : $item->category?->name }}</div>
                            <div class="break-all">
                                {{ $item->email ?? '–' }}
                                @if ($item->email_changed_at) <span class="text-xs font-semibold text-amber-800">geändert {{ $item->email_changed_at->isoFormat('DD.MM. HH:mm') }}</span> @endif
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="tabular-nums" @if ($item->surcharge_cents > 0) title="inkl. {{ Money::format($item->surcharge_cents) }} Aufpreis Nichtmitglied" @endif>{{ Money::format($item->price_cents) }}</span>
                                <span class="chip {{ $item->status->chipClass() }}">{{ $item->status->label() }}</span>
                                @if ($groupSize > 1)
                                    <span class="chip bg-amber-50 text-amber-900" title="Der Besteller möchte diese Tickets nur zusammen. „Gruppe nachrücken“ teilt alle {{ $groupSize }} gemeinsam zu, wenn genug frei ist.">nur zusammen ({{ $groupSize }})</span>
                                @endif
                            </div>
                            <div class="flex flex-wrap gap-1 md:justify-end">
                                @foreach ($actions as $a)
                                    <form method="POST" action="{{ route('fanclub.admin.trips.items.update', ['trip' => $trip, 'item' => $item]) }}"
                                          @if ($a['confirm']) data-confirm="{{ $a['confirm'] }}" data-confirm-ok="{{ $a['label'] }}" @endif>
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="action" value="{{ $a['action'] }}">
                                        <button type="submit" class="{{ $a['class'] }}">{{ $a['label'] }}</button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($order->paymentRequests->isNotEmpty())
                    <div class="mt-3 grid gap-1 rounded-xl bg-chalk px-4 py-3 text-sm">
                        @foreach ($order->paymentRequests as $pr)
                            <div class="flex flex-wrap justify-between gap-2">
                                <span>Zahlungsaufforderung <b>{{ $pr->reference }}</b> vom {{ $pr->sent_at->isoFormat('DD.MM.') }}, fällig {{ $pr->due_on->isoFormat('DD.MM.YYYY') }}</span>
                                <span>
                                    <b class="tabular-nums">{{ Money::format($pr->amount_cents) }}</b>
                                    @if ($pr->isPaid())
                                        <span class="chip bg-green-50 text-green-800">bezahlt {{ $pr->paid_at->isoFormat('DD.MM.') }}</span>
                                    @elseif ($pr->due_on->lt(today()))
                                        <span class="chip bg-red-50 text-red-800">überfällig</span>
                                    @else
                                        <span class="chip">offen</span>
                                    @endif
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </article>
        @empty
            <div class="card mt-3"><p class="text-sm text-zinc-600">{{ $totalOrders === 0 ? 'Noch keine Bestellungen.' : 'Keine Bestellung passt zum Filter.' }}</p></div>
        @endforelse
    </div>

    <details class="card mt-6">
        <summary class="cursor-pointer text-2xl font-display font-bold">Änderungsprotokoll ({{ $log->count() }})</summary>
        @if ($log->isEmpty())
            <p class="mt-3 text-sm text-zinc-600">Noch keine Einträge.</p>
        @else
            <div class="mt-3 divide-y divide-zinc-200 text-sm">
                @foreach ($log as $entry)
                    <div class="grid gap-1 py-2 sm:grid-cols-[9rem_12rem_minmax(0,1fr)]">
                        <span class="text-zinc-600">{{ $entry->created_at->isoFormat('DD.MM. HH:mm') }}</span>
                        <span>
                            {{ $entry->user?->full_name ?? 'System' }}
                            @if ($entry->isSupport()) <span class="chip bg-amber-50 text-amber-900">Support</span> @endif
                        </span>
                        <span>
                            <b>{{ $logLabels[$entry->action] ?? $entry->action }}</b>
                            @if (isset($entry->data['reference'])) · {{ $entry->data['reference'] }} @endif
                            @if (isset($entry->data['amount_cents'])) · {{ Money::format($entry->data['amount_cents']) }} @endif
                            @if (isset($entry->data['email']['to'])) · {{ $entry->data['email']['from'] ?? '' }} → {{ $entry->data['email']['to'] }} @endif
                            @if (isset($entry->data['subject'])) · „{{ $entry->data['subject'] }}“ @endif
                            @if (isset($entry->data['type'])) · {{ $entry->data['type'] === 'bus' ? 'Busliste' : 'Vereinsliste' }}, {{ $entry->data['rows'] ?? 0 }} Zeilen @endif
                        </span>
                    </div>
                @endforeach
            </div>
        @endif
    </details>
</x-layouts.app>
