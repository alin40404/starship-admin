<!DOCTYPE html>
<html lang="{{ $currentLanguage['code'] ?? str_replace('_', '-', app()->getLocale()) }}" dir="{{ $currentLanguage['direction'] ?? 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', ($siteBranding['name'] ?? '') ?: config('app.name', 'Starship'))</title>
    <style>
        :root {
            --s-bg: #f5f7fb;
            --s-card: #fff;
            --s-text: #0f172a;
            --s-muted: #64748b;
            --s-accent: #2563eb;
            --s-border: rgba(15, 23, 42, 0.1);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif;
            color: var(--s-text);
            background: linear-gradient(180deg, #eef2ff, var(--s-bg));
        }
        .wrap { max-width: 720px; margin: 0 auto; padding: 3rem 1.25rem; }
        .card {
            background: var(--s-card);
            border: 1px solid var(--s-border);
            border-radius: 14px;
            padding: 1.75rem;
            box-shadow: 0 16px 40px rgba(15, 23, 42, 0.06);
        }
        h1 { margin: 0 0 0.35rem; font-size: 1.4rem; }
        .sub { margin: 0 0 1.25rem; color: var(--s-muted); font-size: 0.95rem; line-height: 1.6; }
        .btn-row { display: flex; flex-wrap: wrap; gap: 0.75rem; }
        .btn, button.btn {
            display: inline-block;
            border: 0;
            border-radius: 8px;
            padding: 0.7rem 1rem;
            background: var(--s-accent);
            color: #fff;
            font-size: 1rem;
            cursor: pointer;
            text-align: center;
            text-decoration: none;
        }
        .btn--ghost {
            background: #fff;
            color: var(--s-accent);
            border: 1px solid var(--s-border);
        }
        form { margin: 0; }
    </style>
    @stack('head')
</head>
<body>
    <div class="wrap">
        <div class="card">
            @yield('content')
        </div>
    </div>
</body>
</html>
