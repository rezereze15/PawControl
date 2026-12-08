<?php

namespace App\Support;

use App\Models\MedicalRecord;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyBatch;
use App\Models\SupplyStockMovement;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The only code that changes how much is left in a batch, so every change is written to the
 * stock history. Callers run these inside DB::transaction(): rows are locked with lockForUpdate
 * so two people saving at the same moment can't both take the last item.
 */
final class SupplyStock
{
    /**
     * Record a delivery: a new batch and a "received" history line.
     *
     * @param  array{quantity: int|string, expires_on?: ?string, received_on?: ?string, lot_number?: ?string, notes?: ?string}  $batch
     */
    public static function receive(MedicalSupply $supply, array $batch, ?int $userId = null): MedicalSupplyBatch
    {
        $quantity = (int) $batch['quantity'];

        $created = $supply->batches()->create([
            'lot_number' => $batch['lot_number'] ?? null,
            'quantity_received' => $quantity,
            'quantity_left' => $quantity,
            'expires_on' => $batch['expires_on'] ?? null,
            'received_on' => $batch['received_on'] ?? MedicalSupplyBatch::clinicToday()->toDateString(),
            'notes' => $batch['notes'] ?? null,
        ]);

        self::log($created, SupplyStockMovement::TYPE_RECEIVED, $quantity, $userId);

        return $created;
    }

    /**
     * Take $quantity for a medical record from the usable batches, the one that expires first
     * first (FEFO). Returns false, changing nothing, if there isn't enough usable stock.
     */
    public static function takeForRecord(MedicalRecord $record, MedicalSupply $supply, int $quantity, ?int $userId): bool
    {
        $batches = $supply->batches()->usable()->firstToExpireFirst()->lockForUpdate()->get();

        if ($batches->sum('quantity_left') < $quantity) {
            return false;
        }

        foreach ($batches as $batch) {
            if ($quantity === 0) {
                break;
            }

            $taken = min($quantity, $batch->quantity_left);
            $batch->update(['quantity_left' => $batch->quantity_left - $taken]);
            self::log($batch, SupplyStockMovement::TYPE_USED, -$taken, $userId, $record);
            $quantity -= $taken;
        }

        return true;
    }

    /**
     * Give back $quantity that a record no longer uses, to the batches it was taken from.
     * The last batch taken from (the one expiring latest) gets its items back first.
     */
    public static function returnFromRecord(MedicalRecord $record, MedicalSupply $supply, int $quantity, ?int $userId): void
    {
        // How much the record still holds from each batch: what it used minus what it gave back.
        $held = SupplyStockMovement::query()
            ->where('medical_record_id', $record->id)
            ->where('medical_supply_id', $supply->id)
            ->groupBy('medical_supply_batch_id')
            ->selectRaw('medical_supply_batch_id, -SUM(quantity_change) AS held')
            ->pluck('held', 'medical_supply_batch_id');

        /** @var Collection<int, MedicalSupplyBatch> $batches */
        $batches = MedicalSupplyBatch::query()
            ->whereIn('id', $held->keys())
            ->firstToExpireFirst()
            ->lockForUpdate()
            ->get()
            ->reverse();

        foreach ($batches as $batch) {
            $back = min($quantity, (int) $held[$batch->id]);

            if ($back > 0) {
                $batch->update(['quantity_left' => $batch->quantity_left + $back]);
                self::log($batch, SupplyStockMovement::TYPE_RETURNED, $back, $userId, $record);
                $quantity -= $back;
            }

            if ($quantity === 0) {
                return;
            }
        }

        // Only possible if the history is missing some use: put the rest in the newest batch.
        if ($quantity > 0) {
            $batch = $supply->batches()->whereNull('disposed_at')->orderByDesc('received_on')->orderByDesc('id')->lockForUpdate()->first()
                ?? $supply->batches()->create([
                    'quantity_received' => 0,
                    'quantity_left' => 0,
                    'received_on' => MedicalSupplyBatch::clinicToday()->toDateString(),
                    'is_opening_stock' => true,
                ]);
            $batch->update(['quantity_left' => $batch->quantity_left + $quantity]);
            self::log($batch, SupplyStockMovement::TYPE_RETURNED, $quantity, $userId, $record);
        }
    }

    /**
     * An admin's correction of one batch, with a reason and a note.
     * Count correction: $amount is what is on the shelf now. Any other reason: how many to take out.
     *
     * @return int the change: negative when items were taken out
     */
    public static function adjust(MedicalSupplyBatch $batch, string $reason, int $amount, string $note, int $userId): int
    {
        $batch = MedicalSupplyBatch::query()->lockForUpdate()->findOrFail($batch->id);
        $newLeft = $reason === 'count_correction' ? $amount : $batch->quantity_left - $amount;

        // Checked again under the lock: a vet may have used some while the form was open.
        if ($newLeft < 0) {
            throw ValidationException::withMessages(['quantity' => "Only {$batch->quantity_left} left in this batch."]);
        }

        $change = $newLeft - $batch->quantity_left;

        $batch->update(['quantity_left' => $newLeft]);
        self::log($batch, SupplyStockMovement::TYPE_ADJUSTED, $change, $userId, null, $reason, $note);

        return $change;
    }

    /**
     * Throw out an expired batch: nothing is left in it and it leaves the batch list.
     *
     * @return int how many items were disposed of
     */
    public static function dispose(MedicalSupplyBatch $batch, ?string $note, int $userId): int
    {
        $batch = MedicalSupplyBatch::query()->lockForUpdate()->findOrFail($batch->id);
        $removed = $batch->quantity_left;

        $batch->update(['quantity_left' => 0, 'disposed_at' => now()]);
        self::log($batch, SupplyStockMovement::TYPE_DISPOSED, -$removed, $userId, null, null, $note);

        return $removed;
    }

    /**
     * Change a batch's lot number, dates or notes (never its amounts). What changed is written
     * to the history, since a new expiration date changes what counts as stock.
     *
     * @param  array{lot_number?: ?string, expires_on?: ?string, received_on?: string, notes?: ?string}  $details
     */
    public static function updateDetails(MedicalSupplyBatch $batch, array $details, int $userId): void
    {
        $batch = MedicalSupplyBatch::query()->lockForUpdate()->findOrFail($batch->id);
        $before = self::describedDetails($batch);
        $batch->fill($details);

        if (! $batch->isDirty()) {
            return;
        }

        $batch->save();
        $after = self::describedDetails($batch);
        $changes = collect($after)
            ->filter(fn (string $value, string $field) => $value !== $before[$field])
            ->map(fn (string $value, string $field) => "{$field}: {$before[$field]} → {$value}")
            ->implode('; ');

        if ($changes !== '') {
            self::log($batch, SupplyStockMovement::TYPE_EDITED, 0, $userId, null, null, mb_substr($changes, 0, 255));
        }
    }

    /** @return array<string, string> */
    private static function describedDetails(MedicalSupplyBatch $batch): array
    {
        return [
            'Lot number' => $batch->lot_number ?? 'none',
            'Expires' => $batch->expires_on?->format('M j, Y') ?? 'no date',
            'Received' => $batch->received_on?->format('M j, Y') ?? 'no date',
        ];
    }

    private static function log(
        MedicalSupplyBatch $batch,
        string $type,
        int $change,
        ?int $userId,
        ?MedicalRecord $record = null,
        ?string $reason = null,
        ?string $note = null,
    ): void {
        SupplyStockMovement::create([
            'medical_supply_id' => $batch->medical_supply_id,
            'medical_supply_batch_id' => $batch->id,
            'type' => $type,
            'quantity_change' => $change,
            'reason' => $reason,
            'note' => $note,
            'medical_record_id' => $record?->id,
            'user_id' => $userId,
        ]);
    }
}
