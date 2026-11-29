<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>UCO Container QR Stickers</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; margin: 16px; color: #141513; }
        .header { background: #1A1C19; color: #FFFFFF; padding: 10px 14px; border-radius: 8px; margin-bottom: 12px; }
        .header h1 { font-size: 13px; margin: 0; color: #B6F500; letter-spacing: 0.4px; }
        .header .sub { font-size: 9px; color: #D6D8D2; margin-top: 2px; }
        table.grid { width: 100%; border-collapse: separate; border-spacing: 10px; }
        td.sticker {
            width: 33.3%;
            border: 1.5px solid #1A1C19;
            border-radius: 10px;
            padding: 10px;
            text-align: center;
            vertical-align: top;
            page-break-inside: avoid;
        }
        .brand {
            display: inline-block;
            background: #B6F500;
            color: #141513;
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 0.6px;
            padding: 2px 8px;
            border-radius: 99px;
            margin-bottom: 6px;
        }
        .qr img { width: 110px; height: 110px; }
        .code { font-size: 13px; font-weight: bold; margin-top: 6px; font-family: monospace; }
        .meta { font-size: 9px; color: #5D5F5B; margin-top: 3px; }
    </style>
</head>
<body>
    <div class="header">
        <h1>UCO TRACE &mdash; CONTAINER QR STICKERS</h1>
        <div class="sub">Total labels: {{ $items->count() }} &bull; Scan with Collector App before loading oil</div>
    </div>
    @if($items->isEmpty())
        <p style="font-size: 12px;">No matching active containers found for QR sticker print.</p>
    @else
        <table class="grid">
            @foreach($items->chunk(3) as $row)
                <tr>
                    @foreach($row as $item)
                        <td class="sticker">
                            <div class="brand">UCO TRACE</div>
                            <div class="qr"><img src="{{ $item['qr_data_uri'] }}" alt="QR"></div>
                            <div class="code">{{ $item['container']->qr_code }}</div>
                            <div class="meta">
                                {{ $item['container']->qualiplast_tier }} ({{ number_format($item['container']->capacity_liters, 0) }}L)
                            </div>
                            <div class="meta">
                                {{ $item['container']->assignedVendor ? $item['container']->assignedVendor->vendor_code . ' - ' . $item['container']->assignedVendor->name : 'Depot Stock' }}
                            </div>
                        </td>
                    @endforeach
                    @for($i = $row->count(); $i < 3; $i++)
                        <td></td>
                    @endfor
                </tr>
            @endforeach
        </table>
    @endif
</body>
</html>
