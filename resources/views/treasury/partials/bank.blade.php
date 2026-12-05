<section class="card text-sm">
    <h2 class="text-2xl">Bankverbindung</h2>
    @if ($bank)
        <dl class="mt-3 grid gap-1 sm:grid-cols-[9rem_minmax(0,1fr)]">
            <dt class="text-zinc-600">Kontoinhaber</dt><dd>{{ $bank['holder'] }}</dd>
            <dt class="text-zinc-600">IBAN</dt><dd class="font-mono">{{ \App\Support\Iban::format($bank['iban']) }}</dd>
            @if ($bank['bic']) <dt class="text-zinc-600">BIC</dt><dd class="font-mono">{{ $bank['bic'] }}</dd> @endif
        </dl>
        <p class="mt-2 text-xs text-zinc-600">Nur lesbar. Ändern können sie die Fanclub-Admins unter Einstellungen.</p>
    @else
        <p class="mt-2 text-zinc-600">Noch keine Bankverbindung hinterlegt. Das machen die Fanclub-Admins unter Einstellungen.</p>
    @endif
</section>
