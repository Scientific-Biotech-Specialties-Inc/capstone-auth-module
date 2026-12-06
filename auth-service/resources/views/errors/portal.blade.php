@php
    $title = match ($status) {
        403 => 'Access denied',
        404 => 'Page not found',
        405 => 'Method not allowed',
        429 => 'Too many requests',
        502, 503, 504 => 'Service unavailable',
        default => 'Something went wrong',
    };
    $portalUrl = rtrim((string) config('app.frontend_url'), '/') . '/';
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>{{ $title }} – SBSI</title>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&amp;display=swap">
    <style>
        body {
            margin: 0;
            background: #F8F9FA;
            color: #1E293B;
            font-family: Poppins, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        }
        main {
            box-sizing: border-box;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 24px;
            padding: 32px 16px;
            text-align: center;
        }
        img { width: min(192px, 50vw); height: auto; }
        h1 { margin: 0; color: #252578; font-size: 24px; line-height: 1.4; }
        a {
            padding: 8px 16px;
            border-radius: 6px;
            background: #252578;
            color: #FFFFFF;
            font-weight: 600;
            text-decoration: none;
        }
        a:hover { background: #2F2F8E; }
        a:focus-visible { outline: 2px solid #2E85D8; outline-offset: 2px; }
    </style>
</head>
<body>
    <main>
        <img src="{{ $portalUrl }}sbsi-mascot.png" width="1494" height="1808" alt="">
        <h1>{{ $status }} · {{ $title }}</h1>
        <a id="go-back" href="{{ $portalUrl }}">Go back</a>
    </main>
    <script>
        if (document.referrer) {
            const back = document.getElementById('go-back');
            const previous = new URL(document.referrer);
            const isPortalPage = !/^\/(?:api|oauth|logout|prs|cms|serms|ticketing|storage)(?:\/|$)/i.test(previous.pathname);
            const isSamePage = previous.origin === location.origin && previous.pathname === location.pathname;

            if (previous.origin === back.origin && !isSamePage && isPortalPage) {
                back.href = previous.href;
            }
        }
    </script>
</body>
</html>
