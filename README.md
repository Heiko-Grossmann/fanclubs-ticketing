# Fanclubs-Ticketing

Mandantenfähige Plattform zur Vergabe von Auswärtsfahrten (Ticket + Busplatz) an Fanclub-Mitglieder.
Fachliche und technische Vorgaben: siehe [CLAUDE.md](CLAUDE.md).

## Lokale Entwicklung (Windows 11 + WSL2 + Docker Desktop)

Voraussetzungen: WSL2 mit Ubuntu, Docker Desktop mit aktivierter WSL-Integration. Das Repository muss im
WSL-Dateisystem liegen (z. B. `~/code/fanclubs-ticketing`), nicht unter `/mnt/c`.

Erstinstallation nach dem Klonen (ohne lokales PHP):

```bash
docker run --rm -u "$(id -u):$(id -g)" -v "$PWD":/opt -w /opt laravelsail/php84-composer:latest composer install
cp .env.example .env
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate
./vendor/bin/sail npm install
./vendor/bin/sail npm run dev
```

Alltag:

```bash
./vendor/bin/sail up -d          # Container starten
./vendor/bin/sail pest           # Tests
./vendor/bin/sail bin pint       # Code-Stil
./vendor/bin/sail npm run dev    # Vite mit Hot Reload
./vendor/bin/sail stop           # Container anhalten
```

App: http://localhost:8000
