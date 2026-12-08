<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManagedSupplyRequest;
use App\Models\MedicalSupply;
use App\Support\SupplyStock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin: add, edit, activate and deactivate medical supplies. Supplies are never deleted;
 * deactivating hides them from low stock alerts but keeps their record. Stock is not edited
 * here: it comes from batches (AdminSupplyBatchController).
 */
class AdminSupplyController extends Controller
{
    public function store(ManagedSupplyRequest $request): RedirectResponse
    {
        // One transaction: the supply and its first batch are saved together, or neither is.
        $supply = DB::transaction(function () use ($request): MedicalSupply {
            $supply = MedicalSupply::create([...$request->supplyData(), 'is_active' => true]);

            if ($batch = $request->firstBatch()) {
                SupplyStock::receive($supply, $batch, (int) $request->user()->getAuthIdentifier());
            }

            return $supply;
        });

        return back()->with('success', "{$supply->name} was added.");
    }

    public function update(ManagedSupplyRequest $request, MedicalSupply $supply): RedirectResponse
    {
        $supply->update($request->supplyData());

        return back()->with('success', "{$supply->name} was updated.");
    }

    public function updateStatus(Request $request, MedicalSupply $supply): RedirectResponse
    {
        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $supply->update(['is_active' => $validated['is_active']]);

        return back()->with('success', $supply->is_active
            ? "{$supply->name} is active again."
            : "{$supply->name} was deactivated.");
    }
}
