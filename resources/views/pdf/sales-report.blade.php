{{-- Sales Reports → Export to PDF (DomPDF), styled like the billing receipt PDF.
     Tables only: DomPDF has no flexbox/grid. DejaVu Sans ships with DomPDF and has the ₱ sign. --}}
@php
    $peso = fn ($amount) => \App\Support\BillingReceipt::peso((float) $amount);
    // "Up 12.5%" / "Down 3%" / null when there is nothing to compare with.
    $trend = fn ($value) => $value === null ? null : ($value >= 0 ? 'Up ' : 'Down ').rtrim(rtrim(number_format(abs($value), 1), '0'), '.').'%';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Sales Report · {{ $rangeLabel }}</title>
<style>
    @page { margin: 14mm 14mm 18mm; }
    * { box-sizing: border-box; }
    body { margin: 0; font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #1a0a3c; }
    table { width: 100%; border-collapse: collapse; }
    td, th { vertical-align: top; }
    .muted { color: #6b7280; }
    .label { font-size: 8.5px; font-weight: bold; text-transform: uppercase; letter-spacing: .4px; color: #6b7280; margin: 0 0 4px; }
    .header { border-bottom: 1px solid #e5e7eb; padding-bottom: 12px; }
    .clinic-name { font-size: 17px; font-weight: bold; margin: 0 0 3px; }
    .title { font-size: 14px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; margin: 0 0 6px; }
    .filters { margin-top: 14px; border: 1px solid #e5e7eb; background: #faf9fd; }
    .filters td { padding: 8px 10px; }
    .kpis { margin-top: 12px; }
    .kpi { border: 1px solid #e5e7eb; padding: 9px 10px; }
    .kpi-value { font-size: 14px; font-weight: bold; margin: 2px 0 0; }
    .records { margin-top: 16px; border: 1px solid #e5e7eb; }
    .records th { font-size: 8px; text-transform: uppercase; text-align: left; padding: 7px 6px; border-bottom: 1px solid #e5e7eb; background: #f5f3ff; }
    .records td { padding: 6px; border-bottom: 1px solid #eeeef3; }
    .records tbody tr:nth-child(even) td { background: #fbfaff; }
    .records thead { display: table-header-group; }
    .records tr { page-break-inside: avoid; }
    .num, .records th.num { text-align: right; white-space: nowrap; }
    .total-row td { background: #f5f3ff; font-weight: bold; font-size: 11px; border-top: 1px solid #e5e7eb; border-bottom: 0; padding: 9px 6px; }
    .empty { padding: 22px 10px; text-align: center; color: #6b7280; }
    .footer { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 8px; color: #6b7280; }
    .page:after { content: "Page " counter(page) " of " counter(pages); }
</style>
</head>
<body>
    <table class="footer">
        <tr>
            <td>{{ $clinic['name'] }} · Sales Report · {{ $rangeLabel }}</td>
            <td style="text-align: right;" class="page"></td>
        </tr>
    </table>

    <table class="header">
        <tr>
            @if ($logo)
            <td style="width: 64px;"><img src="{{ $logo }}" alt="" style="width: 56px; height: 56px;"></td>
            @endif
            <td style="padding-top: 4px;">
                <p class="clinic-name">{{ $clinic['name'] }}</p>
                <div class="muted">{{ $clinic['address'] }}</div>
                <div class="muted">Contact: {{ $clinic['contact'] }}</div>
            </td>
            <td style="width: 200px; text-align: right;">
                <p class="title">Sales Report</p>
                <div class="muted">Generated</div>
                <div style="font-weight: bold;">{{ $generatedAt }}</div>
            </td>
        </tr>
    </table>

    <table class="filters">
        <tr>
            <td style="width: 25%;">
                <p class="label">Period</p>
                <div style="font-weight: bold;">{{ $periodLabel }}</div>
            </td>
            <td style="width: 40%;">
                <p class="label">Dates</p>
                <div style="font-weight: bold;">{{ $rangeLabel }}@if ($throughLabel) <span class="muted" style="font-weight: normal;">({{ $throughLabel }})</span>@endif</div>
            </td>
            <td style="width: 35%;">
                <p class="label">Included</p>
                <div>Bills marked Paid, by date paid ({{ $timezone }})</div>
            </td>
        </tr>
    </table>

    <table class="kpis">
        <tr>
            @foreach ([
                ['Total revenue', $peso($totals['revenue']), $change['revenue']],
                ['Paid bills', number_format($totals['bills']), $change['bills']],
                ['Average bill', $peso($totals['averageBill']), $change['averageBill']],
            ] as [$kpiLabel, $kpiValue, $kpiChange])
            <td class="kpi" style="width: 33.33%;">
                <p class="label">{{ $kpiLabel }}</p>
                <p class="kpi-value">{{ $kpiValue }}</p>
                @if ($trend($kpiChange))
                <div class="muted" style="margin-top: 2px;">{{ $trend($kpiChange) }} vs {{ $compareLabel }}</div>
                @endif
            </td>
            @endforeach
        </tr>
    </table>

    <table class="records">
        <thead>
            <tr>
                <th style="width: 22px;">#</th>
                <th style="width: 82px;">Date paid</th>
                <th style="width: 92px;">Receipt no.</th>
                <th>Customer</th>
                <th>Pet</th>
                <th>Service</th>
                <th style="width: 48px;">Method</th>
                <th class="num" style="width: 80px;">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($records as $i => $row)
            <tr>
                <td class="muted">{{ $i + 1 }}</td>
                <td>{{ $row['paidOn'] }}<div class="muted">{{ $row['paidTime'] }}</div></td>
                <td>{{ $row['receiptNo'] }}</td>
                <td>{{ $row['customer'] }}</td>
                <td>{{ $row['pet'] }}</td>
                <td>{{ $row['service'] }}</td>
                <td>{{ $row['method'] }}</td>
                <td class="num">{{ $peso($row['amount']) }}</td>
            </tr>
            @empty
            <tr><td colspan="8" class="empty">No bills were paid in this period.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr class="total-row">
                <td colspan="7">Total revenue · {{ number_format($totals['bills']) }} {{ $totals['bills'] === 1 ? 'bill' : 'bills' }}</td>
                <td class="num">{{ $peso($totals['revenue']) }}</td>
            </tr>
        </tfoot>
    </table>

    <p class="muted" style="margin-top: 10px; font-size: 8px;">
        Amounts are money received: paid at the desk plus any down payment paid online at booking.
    </p>
</body>
</html>
