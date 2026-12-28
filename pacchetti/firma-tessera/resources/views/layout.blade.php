<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titolo') - {{ config('firma-tessera.nome') }}</title>
    <style>
        :root { color-scheme: light dark; }
        body { font: 1rem/1.5 system-ui, sans-serif; max-width: 52rem; margin: 0 auto; padding: 1.5rem 1rem; }
        h1 { font-size: 1.6rem; } h2 { font-size: 1.2rem; margin-top: 2rem; }
        ul { list-style: none; padding: 0; } li { border-top: 1px solid #8886; padding: .75rem 0; }
        small { opacity: .8; } details { margin-top: .25rem; } details form { padding: .5rem 0; }
        .bottone { display: inline-block; font: inherit; padding: .5rem 1rem; border: 1px solid #06c; border-radius: .25rem; background: #06c; color: #fff; text-decoration: none; cursor: pointer; }
        .avviso { border-left: 4px solid #06c; padding: .5rem 1rem; } .errore { border-color: #c33; }
    </style>
</head>
<body>
    <main>
        <h1>@yield('titolo')</h1>
        @yield('contenuto')
    </main>
</body>
</html>
