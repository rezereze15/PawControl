<?php

namespace App\Http\Controllers;

use App\Support\SalesReport;
use App\Support\SalesReportPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Clinic owner → Sales Reports → Export to PDF: the period on screen as a download.
 */
class OwnerSalesReportPdfController extends Controller
{
    public function show(Request $request): Response
    {
        // The same period (and custom dates) as the report on screen; SalesReport checks
        // them and falls back to This month.
        $text = fn (string $key) => is_string($request->query($key)) ? $request->query($key) : null;
        $data = SalesReportPdf::data($text('period') ?? SalesReport::DEFAULT_PERIOD, from: $text('from'), to: $text('to'));

        return response(SalesReportPdf::pdf($data), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$data['fileName'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
