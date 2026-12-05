{{--
    The frame for every PDF Ta'aleem draws with dompdf (App\Support\Files\Pdf). dompdf reads
    CSS 2.1 only: tables for layout, no flex, grid or CSS variables. DejaVu Sans has the ₦ sign.
    Views extend it and fill the "content" section; pass $title (and $footer for the left of the footer).
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 14mm 14mm 16mm; }
        * { box-sizing: border-box; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; color: #101828; line-height: 1.4; margin: 0; }
        h1, h2, h3, p { margin: 0; }
        table { border-collapse: collapse; width: 100%; }
        .page { page-break-after: always; }
        .page:last-child { page-break-after: auto; }
        .accent { height: 5px; background: #5a5cd6; border-radius: 3px; margin-bottom: 14px; }
        .letterhead td { vertical-align: middle; }
        .letterhead { border-bottom: 2px solid #5a5cd6; margin-bottom: 14px; }
        .letterhead .crest { width: 62px; padding: 0 12px 12px 0; }
        .letterhead .crest img { width: 56px; height: 56px; }
        .initials { width: 56px; height: 56px; line-height: 56px; text-align: center; background: #5a5cd6; color: #fff; font-weight: bold; font-size: 18pt; border-radius: 8px; }
        .school-name { font-size: 15pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.3px; }
        .small { font-size: 8.5pt; color: #566074; }
        .muted { color: #566074; }
        .doc { text-align: right; padding-bottom: 12px; }
        .doc-label { display: inline-block; background: #5a5cd6; color: #fff; font-size: 7.5pt; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; padding: 4px 8px; border-radius: 4px; }
        .doc-title { font-size: 13pt; font-weight: bold; margin-top: 6px; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .right { text-align: right; }
        .bold { font-weight: bold; }
        .box { background: #eef0fd; border-radius: 6px; padding: 9px 12px; }
        .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7.5pt; color: #8a93a6; }
    </style>
</head>
<body>
    <div class="footer">
        <table><tr>
            <td>{{ $footer ?? '' }}</td>
            <td class="right">Powered by Ta’aleem · {{ now()->format('j M Y, H:i') }}</td>
        </tr></table>
    </div>

    @yield('content')
</body>
</html>
