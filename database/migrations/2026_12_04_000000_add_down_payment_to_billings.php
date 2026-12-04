<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The ₱200 down payment the customer paid online when booking is credited on the bill:
 * the clerk collects the total minus it. Kept on the bill so old receipts never change.
 *
 * Backfill: bills not paid yet get the credit when their visit was an online booking
 * (not an emergency walk-in). Paid bills keep 0, as they were settled in full.
 */
return new class extends Migration
{
    private const DOWN_PAYMENT = 200;

    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table): void {
            $table->decimal('down_payment', 10, 2)->default(0);
        });

        $unpaidFromBookings = DB::table('billings')
            ->join('medical_records', 'medical_records.id', '=', 'billings.medical_record_id')
            ->join('appointments', 'appointments.id', '=', 'medical_records.appointment_id')
            ->where('billings.status', '!=', 'Paid')
            ->where('appointments.is_emergency', false)
            ->pluck('billings.id');

        if ($unpaidFromBookings->isNotEmpty()) {
            DB::table('billings')->whereIn('id', $unpaidFromBookings)->update(['down_payment' => self::DOWN_PAYMENT]);
        }
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table): void {
            $table->dropColumn('down_payment');
        });
    }
};
