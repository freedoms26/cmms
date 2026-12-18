<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>PM Checklist {{ $header['Machine Number'] ?? $header['Machine Type'] }}</title>
    <style>
        @page { margin: 24px 28px; }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 10px;
            color: #1e293b;
        }

        h1, p { margin: 0; }

        .head {
            border-bottom: 2px solid #1e293b;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .head table {
            width: 100%;
            border-collapse: collapse;
        }

        .head td {
            padding: 0;
            vertical-align: middle;
        }

        .head .logo {
            width: 130px;
            text-align: right;
        }

        .head .logo img {
            width: 130px;
        }

        .head h1 {
            font-size: 16px;
            letter-spacing: 1px;
        }

        .head .sub {
            margin-top: 2px;
            color: #64748b;
        }

        table.info {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 10px;
        }

        table.info td {
            padding: 4px 6px 4px 0;
            vertical-align: bottom;
        }

        table.info .label { color: #64748b; }

        table.info .value {
            font-weight: bold;
            border-bottom: 1px solid #cbd5e1;
        }

        @include('pm-schedules.partials.checklist-pdf-styles')

        .footer-note {
            margin-top: 10px;
            font-size: 8px;
            color: #94a3b8;
            text-align: right;
        }
    </style>
</head>
<body>
    <div class="head">
        <table>
            <tr>
                <td>
                    <h1>PM CHECKLIST</h1>
                    <p class="sub">{{ $blank ? 'Blank form for '.$header['Machine Type'].'. Fill in by hand.' : 'Recorded result' }}</p>
                </td>
                <td class="logo"><img src="{{ public_path('bekaert-logo.jpg') }}" alt="Bekaert"></td>
            </tr>
        </table>
    </div>

    @php($fields = array_chunk($header, 2, true))
    <table class="info">
        <colgroup>
            <col style="width: 90px">
            <col>
            <col style="width: 18px">
            <col style="width: 90px">
            <col>
        </colgroup>
        @foreach ($fields as $row)
            <tr>
                @foreach ($row as $label => $value)
                    <td class="label">{{ $label }}</td>
                    <td class="value">{{ $value ?? ($blank ? "\u{00A0}" : '-') }}</td>
                    @if (! $loop->last)
                        <td></td>
                    @endif
                @endforeach
                @if (count($row) === 1)
                    <td></td><td></td><td></td>
                @endif
            </tr>
        @endforeach
    </table>

    @include('pm-schedules.partials.checklist-pdf-table', ['items' => $items, 'results' => $results])

    <p class="footer-note">Generated {{ $generatedAt }}</p>
</body>
</html>
