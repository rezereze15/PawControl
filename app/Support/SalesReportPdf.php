<?php

namespace App\Support;

use App\Models\Billing;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Sales Reports → Export to PDF: the period on screen, its totals, and every bill paid in
 * it (the records behind the total revenue), rendered server-side with DomPDF.
 */
final class SalesReportPdf
{
    /** How the period buttons read on screen (Owner/modules/SalesReports.jsx). */
    private const PERIOD_LABELS = [
        'today' => 'Today',
        'week' => 'This week',
        'month' => 'This month',
        'year' => 'This year',
        SalesReport::CUSTOM => 'Custom dates',
    ];

    /** @return array<string, mixed> */
    public static function data(string $period, ?CarbonInterface $now = null, ?string $from = null, ?string $to = null): array
    {
        $now = CarbonImmutable::instance($now ?? now())->setTimezone(SalesReport::timezone());
        [$period, $start, $end] = SalesReport::resolve($period, $now, $from, $to);
        // The report on screen (cached): its comparison figures, so the PDF says the same.
        $report = SalesReport::build($period, $now, $from, $to);

        $bills = SalesReport::paidBills($start, $end)
            ->load(['medicalRecord.pet', 'medicalRecord.appointment.user', 'medicalRecord.appointment.pet'])
            ->sortBy([fn (Billing $a, Billing $b) => $a->paid_at <=> $b->paid_at, ['id', 'asc']])
            ->values();

        $records = $bills->map(function (Billing $billing) {
            $record = $billing->medicalRecord;
            $pet = $record?->pet;
            $paidAt = $billing->paid_at->toImmutable()->setTimezone(SalesReport::timezone());

            return [
                'receiptNo' => $billing->receiptNumber(),
                'paidOn' => $paidAt->format('M j, Y'),
                'paidTime' => $paidAt->format('g:i A'),
                'customer' => $record?->appointment?->ownerName() ?? 'Unknown owner',
                'pet' => $pet?->petName ?? 'Unknown pet',
                'service' => $record?->service_type ?: ($billing->items->first()?->description ?? 'Visit'),
                'method' => Billing::PAYMENT_METHODS[$billing->payment_method] ?? '—',
                'amount' => round(SalesReport::amountCollected($billing), 2),
            ];
        })->all();

        $totals = SalesReport::totals($bills);

        return [
            'clinic' => BillingReceipt::CLINIC,
            'periodLabel' => self::PERIOD_LABELS[$period],
            'rangeLabel' => SalesReport::rangeLabel($start, $end),
            // A range that runs up to right now is only complete up to the moment of export.
            'throughLabel' => $end->equalTo($now) ? 'up to '.$now->format('g:i A') : null,
            'compareLabel' => $report['compareLabel'],
            'change' => $report['change'],
            'generatedAt' => $now->format('F j, Y, g:i A'),
            'timezone' => SalesReport::timezone(),
            'totals' => $totals,
            'records' => $records,
            'fileName' => 'sales-report-'.$start->toDateString().($start->isSameDay($end) ? '' : '-to-'.$end->toDateString()).'.pdf',
        ];
    }

    /**
     * @param  array<string, mixed>  $data  from data()
     */
    public static function pdf(array $data): string
    {
        return Pdf::loadView('pdf.sales-report', [...$data, 'logo' => BillingReceipt::logoDataUri()])
            ->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();
    }
}
