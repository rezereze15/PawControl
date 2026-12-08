<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplyAdjustmentRequest;
use App\Http\Requests\SupplyBatchRequest;
use App\Models\MedicalSupply;
use App\Models\MedicalSupplyBatch;
use App\Models\SupplyStockMovement;
use App\Support\SupplyStock;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin: a supply's batches. Stock only changes here (add, adjust, dispose) or when a vet
 * saves a medical record, and every change is written to the stock history.
 */
class AdminSupplyBatchController extends Controller
{
    /** The View batches window shows this many of the latest history lines. */
    public const HISTORY_LIMIT = 100;

    /** JSON for the View batches window: every batch (next to be used first), then the stock history. */
    public function index(MedicalSupply $supply): JsonResponse
    {
        $batches = $supply->batches()->firstToExpireFirst()->get();
        $next = $batches->first(fn (MedicalSupplyBatch $batch) => $batch->status() === MedicalSupplyBatch::STATUS_USABLE);
        $usable = $batches->filter(fn (MedicalSupplyBatch $batch) => $batch->status() === MedicalSupplyBatch::STATUS_USABLE);
        $expired = $batches->filter(fn (MedicalSupplyBatch $batch) => $batch->status() === MedicalSupplyBatch::STATUS_EXPIRED);

        return response()->json([
            'supply' => [
                'id' => $supply->id,
                'name' => $supply->name,
                'category' => $supply->category,
                'unitOfMeasure' => $supply->unit_of_measure,
                'reorderLevel' => $supply->reorder_level,
                'isActive' => $supply->is_active,
                'stockQuantity' => (int) $usable->sum('quantity_left'),
                'expiredQuantity' => (int) $expired->sum('quantity_left'),
            ],
            'batches' => $batches->map(fn (MedicalSupplyBatch $batch) => $this->batchRow($batch, $next?->id))->values(),
            'history' => $this->history($supply, $batches),
            'historyLimit' => self::HISTORY_LIMIT,
        ]);
    }

    public function store(SupplyBatchRequest $request, MedicalSupply $supply): RedirectResponse
    {
        $batch = DB::transaction(fn () => SupplyStock::receive($supply, $request->newBatch(), $this->userId($request)));
        $quantity = $batch->quantity_received;

        return back()->with('success', "Added {$quantity} {$supply->unitLabel($quantity)} of {$supply->name}.");
    }

    /** Lot number, dates and notes only. */
    public function update(SupplyBatchRequest $request, MedicalSupply $supply, MedicalSupplyBatch $batch): RedirectResponse
    {
        if ($batch->disposed_at !== null) {
            throw ValidationException::withMessages(['lot_number' => 'This batch was disposed of, so its details can\'t change.']);
        }

        DB::transaction(fn () => SupplyStock::updateDetails($batch, $request->validated(), $this->userId($request)));

        return back()->with('success', "{$batch->fresh()->label()} was updated.");
    }

    public function adjust(SupplyAdjustmentRequest $request, MedicalSupply $supply, MedicalSupplyBatch $batch): RedirectResponse
    {
        $validated = $request->validated();
        $change = DB::transaction(fn () => SupplyStock::adjust(
            $batch,
            $validated['reason'],
            (int) $validated['quantity'],
            $validated['note'],
            $this->userId($request),
        ));
        $amount = abs($change);
        $what = "{$amount} {$supply->unitLabel($amount)}";

        return back()->with('success', $change < 0
            ? "Took {$what} out of {$batch->label()}."
            : "Added {$what} to {$batch->label()}.");
    }

    /** Throw out an expired batch. Usable batches are corrected with Adjust instead. */
    public function dispose(Request $request, MedicalSupply $supply, MedicalSupplyBatch $batch): RedirectResponse
    {
        $validated = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        if ($batch->status() !== MedicalSupplyBatch::STATUS_EXPIRED) {
            throw ValidationException::withMessages([
                'note' => 'Only an expired batch with items left can be disposed of. Use Adjust for anything else.',
            ]);
        }

        $note = trim((string) ($validated['note'] ?? '')) ?: null;
        $removed = DB::transaction(fn () => SupplyStock::dispose($batch, $note, $this->userId($request)));

        return back()->with('success', "Disposed of {$removed} expired {$supply->unitLabel($removed)} from {$batch->label()}.");
    }

    /** @return array<string, mixed> */
    private function batchRow(MedicalSupplyBatch $batch, ?int $nextId): array
    {
        $status = $batch->status();
        $days = $batch->daysUntilExpiry();

        return [
            'id' => $batch->id,
            'label' => $batch->label(),
            'lotNumber' => $batch->lot_number,
            'isOpeningStock' => $batch->is_opening_stock,
            'quantityReceived' => $batch->quantity_received,
            'quantityLeft' => $batch->quantity_left,
            'receivedOn' => $batch->received_on->toDateString(),
            'receivedOnLabel' => $batch->received_on->format('M j, Y'),
            'expiresOn' => $batch->expires_on?->toDateString(),
            'expiresOnLabel' => $batch->expires_on?->format('M j, Y'),
            'daysUntilExpiry' => $days,
            'isExpiringSoon' => $status === MedicalSupplyBatch::STATUS_USABLE && $days !== null && $days <= MedicalSupply::EXPIRING_SOON_DAYS,
            'status' => $status,
            'isNext' => $batch->id === $nextId,
            'notes' => $batch->notes,
            'disposedOnLabel' => $batch->disposed_at?->timezone($this->clinicTimezone())->format('M j, Y'),
        ];
    }

    /**
     * The latest history lines, newest first. An expiry is not a saved line (nothing changes
     * in the batch at midnight), so it is added here from the batch's expiration date.
     *
     * @param  iterable<MedicalSupplyBatch>  $batches
     * @return list<array{id: string, at: string, date: string, change: ?int, type: string, batch: string, what: string, by: string}>
     */
    private function history(MedicalSupply $supply, iterable $batches): array
    {
        $timezone = $this->clinicTimezone();
        $lines = [];
        $movements = $supply->stockMovements()
            // roleID: the user's role name is worked out from it.
            ->with(['batch', 'user:id,name,roleID', 'medicalRecord:id'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::HISTORY_LIMIT)
            ->get();

        foreach ($movements as $line) {
            $lines[] = [
                'id' => 'line-'.$line->id,
                'at' => $line->created_at->timezone($timezone)->toIso8601String(),
                'date' => $line->created_at->timezone($timezone)->format('M j, Y'),
                'change' => $line->quantity_change,
                'type' => $line->type,
                'batch' => $line->batch->label(),
                'what' => $this->describe($line),
                'by' => $line->user ? $line->user->name.' · '.$this->roleLabel($line->user->role) : 'System',
            ];
        }

        $oldestShown = count($lines) >= self::HISTORY_LIMIT ? $lines[count($lines) - 1]['at'] : null;

        foreach ($batches as $batch) {
            // An expired batch that still had items, or was disposed of because it expired.
            if (! $batch->isExpired() || $batch->status() === MedicalSupplyBatch::STATUS_USED_UP) {
                continue;
            }

            $stoppedCounting = $batch->expires_on->toDateString().' 00:00:00';
            $at = CarbonImmutable::parse($stoppedCounting, $timezone)->addDay();

            if ($oldestShown !== null && $at->toIso8601String() < $oldestShown) {
                continue;
            }

            $lines[] = [
                'id' => 'expired-'.$batch->id,
                'at' => $at->toIso8601String(),
                'date' => $at->format('M j, Y'),
                'change' => null,
                'type' => 'expired',
                'batch' => $batch->label(),
                'what' => 'Batch expired, no longer counted in stock',
                'by' => 'System',
            ];
        }

        // Newest first. Every time has the clinic's offset, so the text sorts like the time.
        usort($lines, fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

        return $lines;
    }

    private function describe(SupplyStockMovement $line): string
    {
        $record = $line->medicalRecord?->number() ?? 'a removed record';
        $what = match ($line->type) {
            SupplyStockMovement::TYPE_OPENING => 'Opening stock: the count from before batches were added',
            SupplyStockMovement::TYPE_RECEIVED => 'Batch added',
            SupplyStockMovement::TYPE_USED => "Used on medical record {$record}",
            SupplyStockMovement::TYPE_RETURNED => "Given back from medical record {$record}",
            SupplyStockMovement::TYPE_ADJUSTED => SupplyStockMovement::REASONS[$line->reason] ?? 'Adjusted',
            SupplyStockMovement::TYPE_DISPOSED => 'Disposed of (expired)',
            SupplyStockMovement::TYPE_EDITED => 'Details changed',
            default => ucfirst($line->type),
        };

        return $line->note ? "{$what}: {$line->note}" : $what;
    }

    private function roleLabel(?string $role): string
    {
        return match ($role) {
            'veterinarian' => 'Vet',
            default => ucfirst((string) $role),
        };
    }

    private function clinicTimezone(): string
    {
        return config('app.clinic_timezone', 'Asia/Manila');
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()->getAuthIdentifier();
    }
}
