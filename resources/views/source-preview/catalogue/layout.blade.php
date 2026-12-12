<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Katalog sintetis')</title>
    <style>
        body { margin: 0 auto; padding: 1.5rem; max-width: 55rem; color: #202124;
               background: #f7fafc; font: 1rem/1.5 system-ui, sans-serif; }
        header, footer { padding: 1rem 0; }
        a { color: #144978; }
        section { margin-block: 1rem; }
        article { margin-block: 0.7rem; padding: 1rem; background: white; border-radius: 0.5rem; }
        svg { width: min(100%, 12rem); height: auto; display: block; }
    </style>
</head>
<body>
    <header><a href="{{ route('home') }}">Katalog sintetis</a> · <a href="{{ route('properties.index') }}">Properti</a></header>
    <main>@yield('content')</main>
    <footer>Data contoh untuk pengujian, bukan penawaran properti.</footer>
</body>
</html>
