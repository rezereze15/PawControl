<?php

namespace App\Support;

use App\Models\Billing;
use App\Models\BillingItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * The pet owner's Payment History: the clinic bills for the pets they own, newest first.
 *
 * Read-only. Each bill is made when the vet completes a visit (billings table) and is
 * shown in the clerk's receipt popup, read-only. The ₱200 booking down payment is not a
 * row of its own: it appears as the "Down payment" line on the bill's receipt, and the
 * booking's payment status is on the Appointments tab.
 *
 * "Mine" means the pet belongs to the user (pets.petOwnerID), the same rule as the
 * Pet Medical Records tab, so emergency walk-ins the clerk created for their pet count too.
 */
final class PaymentHistory
{
    /** @return list<array<string, mixed>> */
    public static function forOwner(User $user): array
    {
        $ownsPet = fn (Builder $pet) => $pet->where('petOwnerID', $user->getAuthIdentifier());

        return collect(self::bills($ownsPet))
            // Newest first; "sortKey" is a sortable clinic-time string.
            ->sortByDesc('sortKey')
            ->values()
            ->all();
    }

    /**
     * Clinic bills. `receipt` has the same shape as the clerk's Billings list
     * (DashboardController::upcomingBillings), so the clerk's BillingReceiptModal can show
     * it read-only; the amount is the receipt total (BillingReceipt::data).
     */
    private static function bills(\Closure $ownsPet): array
    {
        return Billing::query()
            ->with(['items', 'veterinarian:id,name', 'payer:id,name', 'medicalRecord.pet', 'medicalRecord.appointment.user', 'medicalRecord.appointment.pet'])
            ->whereHas('medicalRecord.pet', $ownsPet)
            ->get()
            ->map(function (Billing $billing) {
                $record = $billing->medicalRecord;
                $appointment = $record->appointment;
                // Paid bills are dated when paid; unpaid ones when the bill was issued.
                $when = ($billing->paid_at ?? $billing->issued_at)->copy()->timezone(config('app.clinic_timezone'));

                return [
                    'id' => 'bill-'.$billing->id,
                    'kind' => 'bill',
                    'pet' => $record->pet?->petName ?? 'Unknown pet',
                    'description' => 'Clinic bill',
                    'service' => $record->service_type ?? 'Appointment',
                    'reference' => $billing->reference_number,
                    'amount' => (float) BillingReceipt::data($billing)['total'],
                    'status' => $billing->status,
                    ...self::moment($when),
                    'visitDate' => $record->visit_date->format('F j, Y'),
                    'receipt' => [
                        'id' => $billing->id,
                        'receiptNo' => $billing->receiptNumber(),
                        'dateIssued' => $billing->issued_at->toDateString(),
                        'owner' => $appointment?->ownerName() ?? $record->pet?->ownerName() ?? 'Unknown owner',
                        'email' => $appointment?->ownerEmail() ?? '',
                        'phone' => $appointment?->ownerPhone() ?? '',
                        'pet' => $record->pet?->petName ?? 'Unknown pet',
                        'petId' => $record->pet_id,
                        'species' => $record->pet?->species,
                        'breed' => $record->pet?->breed,
                        'veterinarian' => $billing->veterinarian?->name,
                        'status' => $billing->status,
                        'items' => $billing->items->map(fn (BillingItem $item) => [
                            'id' => $item->id,
                            'description' => $item->description,
                            'qty' => $item->quantity,
                            'unitPrice' => (float) $item->unit_price,
                        ])->values()->all(),
                        'discount' => (float) $billing->discount,
                        'downPayment' => (float) $billing->down_payment,
                        'notes' => $billing->notes ?? '',
                        'referenceNumber' => $billing->reference_number ?? '',
                        'paidAt' => $billing->paid_at?->toDateString(),
                        'paidBy' => $billing->payer?->name,
                    ],
                ];
            })
            ->all();
    }

    /** @return array{day: string, when: string, sortKey: string} */
    private static function moment(CarbonInterface $time): array
    {
        return [
            'day' => $time->format('Y-m-d'),
            'when' => $time->format('M j, Y, g:i A'),
            'sortKey' => $time->format('Y-m-d H:i:s'),
        ];
    }
}
