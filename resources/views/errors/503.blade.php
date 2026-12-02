{{-- Maintenance page. Pre-rendered by "artisan down --render" during deploys: no assets, no database, no fanclub context. --}}
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="15">
    <title>Gleich wieder da – {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f4f5; color: #18181b;
               font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        main { max-width: 28rem; margin: 1.5rem; padding: 2rem; background: #fff; border-radius: 1rem;
               box-shadow: 0 1px 3px rgb(0 0 0 / .1); text-align: center; }
        h1 { font-size: 1.5rem; margin: 0 0 .75rem; }
        p { margin: .5rem 0; line-height: 1.5; color: #3f3f46; }
        small { color: #71717a; }
    </style>
</head>
<body>
    <main>
        <h1>Gleich wieder da</h1>
        <p>Wir spielen gerade eine neue Version ein. Das dauert meist nur wenige Sekunden.</p>
        <p>Die Seite lädt sich automatisch neu.</p>
        <p>Hast du gerade eine Buchung abgeschickt und siehst diese Seite? Dann schau danach auf der Seite der Fahrt nach, ob deine Bestellung dort steht, und schick sie sonst noch einmal ab.</p>
        <small>{{ config('app.name') }}</small>
    </main>
</body>
</html>
