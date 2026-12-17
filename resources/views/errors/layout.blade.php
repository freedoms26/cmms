<!doctype html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>@yield('title') - {{ config('app.name', 'FreeDOMS') }}</title>
    <link rel="icon" href="{{ asset('FreeDOMS.ico') }}" sizes="any">

    {{--
        Self-contained on purpose, like offline.blade.php: no @vite, no
        auth(), no session, no CDN. These pages render when the database or
        the session store is down, so they cannot depend on either. Colors
        and radii are copied from the DESIGN.md tokens.
    --}}
    <style>
        *, *::before, *::after { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            font-size: 16px;
            line-height: 1.5;
            background: #F8FAFC;
            color: #1E293B;
        }

        main {
            width: 100%;
            max-width: 460px;
            background: #fff;
            border: 1px solid #CBD5E1;
            border-radius: 16px;
            padding: 24px 20px;
        }

        @media (min-width: 480px) {
            main { padding: 32px 28px; }
        }

        header {
            font-weight: 700;
            font-size: 15px;
            color: #475569;
            margin-bottom: 20px;
        }

        h1 {
            font-size: 22px;
            line-height: 1.25;
            margin: 0 0 8px;
        }

        p { margin: 0 0 16px; color: #334155; }

        .notice {
            border: 1px solid #F59E0B;
            background: #FFFBEB;
            color: #78350F;
            border-radius: 10px;
            padding: 12px 14px;
            margin: 0 0 16px;
        }

        .notice strong { display: block; color: #78350F; }

        h2 {
            font-size: 15px;
            margin: 0 0 6px;
        }

        ol {
            margin: 0 0 20px;
            padding-left: 22px;
            color: #334155;
        }

        li + li { margin-top: 6px; }

        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .btn {
            appearance: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 10px 18px;
            border-radius: 10px;
            border: 1px solid #0369A1;
            font: inherit;
            font-size: 15px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            flex: 1 1 auto;
        }

        .btn-primary { background: #0369A1; color: #fff; }
        .btn-primary:hover { background: #075985; border-color: #075985; }
        .btn-primary:active { background: #0C4A6E; border-color: #0C4A6E; }

        .btn-outline { background: #fff; color: #0369A1; }
        .btn-outline:hover { background: #F0F9FF; }
        .btn-outline:active { background: #E0F2FE; }

        .btn:focus-visible {
            outline: 3px solid #0369A1;
            outline-offset: 2px;
        }

        footer {
            margin-top: 20px;
            padding-top: 12px;
            border-top: 1px solid #E2E8F0;
            font-size: 13px;
            color: #475569;
        }

        footer code {
            font-family: inherit;
            font-weight: 700;
            color: #1E293B;
        }
    </style>
</head>

<body>
    <main>
        <header>{{ config('app.name', 'FreeDOMS') }}</header>

        <h1>@yield('heading')</h1>

        @yield('content')

        <div class="actions">
            @yield('actions')
        </div>

        @hasSection('reference')
            <footer>@yield('reference')</footer>
        @endif
    </main>

    <script>
        // "Back to the form" keeps what was typed in most mobile browsers.
        // Opened directly (no history), it falls back to the dashboard.
        document.querySelectorAll('[data-action="back"]').forEach(function (button) {
            button.addEventListener('click', function () {
                if (window.history.length > 1) {
                    window.history.back();
                } else {
                    window.location.href = @json(url('/dashboard'));
                }
            });
        });

        document.querySelectorAll('[data-action="reload"]').forEach(function (button) {
            button.addEventListener('click', function () {
                window.location.reload();
            });
        });
    </script>
</body>

</html>
