{{--
    500/503 pages. Deliberately self-contained (no database, session, auth or built CSS),
    because any of those may be what failed.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} – {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #f4f6f5; color: #1a2421;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; text-align: center; padding: 1rem; }
        .code { font-size: 3.5rem; font-weight: 700; color: #1d5242; margin: 0; }
        h1 { font-size: 1.5rem; margin: .75rem 0 .5rem; }
        p { color: #4d5b55; max-width: 28rem; margin: 0 auto 1.5rem; line-height: 1.5; }
        a { display: inline-block; background: #1d5242; color: #fff; text-decoration: none; padding: .6rem 1.25rem; border-radius: 999px; font-weight: 600; }
        a:focus-visible { outline: 2px solid #1d5242; outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <p class="code">{{ $code }}</p>
        <h1>{{ $title }}</h1>
        <p>{{ $text }}</p>
        <a href="/">Back to the start page</a>
    </main>
</body>
</html>
