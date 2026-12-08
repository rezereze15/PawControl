<?php

namespace Tests\Feature;

use App\Models\MedicalSupply;
use App\Models\MedicalSupplyBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Supply batches (admin). Stock is the total of usable batches: added with Add Batch,
 * corrected with Adjust, thrown out with Dispose. The migrations turn each seeded supply's
 * stock into an "Opening stock" batch, e.g. Rabies Vaccine: 10 vials, reorder at 10.
 */
class SupplyBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        // 09:00 at the clinic (Asia/Manila) on Dec 8.
        $this->travelTo('2026-12-08 01:00:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'Active']);
    }

    public function test_seeded_stock_became_opening_batches(): void
    {
        $rabies = $this->supply('Rabies Vaccine');
        $batch = $rabies->batches()->sole();

        $this->assertTrue($batch->is_opening_stock);
        $this->assertSame([10, 10], [$batch->quantity_received, $batch->quantity_left]);
        $this->assertNull($batch->expires_on, 'The real date is unknown, so it is left empty.');
        $this->assertSame('Opening stock', $batch->label());
        $this->assertSame(10, $rabies->stock_quantity);

        $line = $rabies->stockMovements()->sole();
        $this->assertSame(['opening', 10, null], [$line->type, $line->quantity_change, $line->user_id]);
    }

    public function test_admin_adds_a_batch(): void
    {
        $rabies = $this->supply('Rabies Vaccine');
        $url = route('admin.supplies.batches.store', $rabies);
        $valid = ['quantity' => '20', 'expires_on' => '2027-10-31', 'received_on' => '2026-12-08', 'lot_number' => ' RV-2612 ', 'notes' => ''];

        // A vaccine needs an expiration date that hasn't passed; nothing arrives in the future.
        $this->actingAs($this->admin)->post($url, [...$valid, 'expires_on' => ''])
            ->assertSessionHasErrors(['expires_on' => 'An expiration date is required for Vaccine supplies.']);
        $this->actingAs($this->admin)->post($url, [...$valid, 'expires_on' => '2026-12-07'])->assertSessionHasErrors('expires_on');
        $this->actingAs($this->admin)->post($url, [...$valid, 'received_on' => '2026-12-09'])
            ->assertSessionHasErrors(['received_on' => 'The date received can\'t be in the future.']);
        $this->actingAs($this->admin)->post($url, [...$valid, 'quantity' => '0'])->assertSessionHasErrors(['quantity' => 'Enter at least 1.']);
        $this->assertSame(1, $rabies->batches()->count());

        $this->actingAs($this->admin)->post($url, $valid)
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Added 20 vials of Rabies Vaccine.');

        $batch = $rabies->batches()->latest('id')->first();
        $this->assertSame('RV-2612', $batch->lot_number, 'Spaces are trimmed.');
        $this->assertNull($batch->notes, 'A blank note is saved as null.');
        $this->assertSame('2027-10-31', $batch->expires_on->toDateString());
        $this->assertSame(30, $rabies->stock_quantity);
        $this->assertFalse($rabies->fresh()->isLowStock());

        $line = $batch->movements()->sole();
        $this->assertSame(['received', 20, $this->admin->id], [$line->type, $line->quantity_change, $line->user_id]);

        // Gloves, gauze and the like may have no expiration date.
        $this->actingAs($this->admin)
            ->post(route('admin.supplies.batches.store', $this->supply('Gauze Pads')), [...$valid, 'expires_on' => ''])
            ->assertSessionHasNoErrors();
    }

    public function test_expired_batches_stop_counting_and_only_they_can_be_disposed(): void
    {
        $rabies = $this->supply('Rabies Vaccine');
        $opening = $rabies->batches()->sole();
        $this->receive($rabies, ['quantity' => '5', 'expires_on' => '2026-12-10']);
        $short = $rabies->batches()->latest('id')->first();
        $this->assertSame(15, $rabies->stock_quantity);

        // A usable batch is fixed with Adjust, not thrown out.
        $this->actingAs($this->admin)
            ->post(route('admin.supplies.batches.dispose', [$rabies, $short]))
            ->assertSessionHasErrors('note');

        // Still usable on Dec 10; from Dec 11 its 5 vials no longer count.
        $this->travelTo('2026-12-10 15:00:00');
        $this->assertSame(15, $rabies->stock_quantity);
        $this->travelTo('2026-12-11 01:00:00');
        $this->assertSame(10, $rabies->stock_quantity);
        $this->assertSame(MedicalSupplyBatch::STATUS_EXPIRED, $short->fresh()->status());
        $this->assertTrue($rabies->fresh()->isLowStock(), '10 usable vials is at the reorder level.');

        $this->actingAs($this->admin)
            ->post(route('admin.supplies.batches.dispose', [$rabies, $short]), ['note' => 'Medical waste pickup'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', "Disposed of 5 expired vials from Batch #{$short->id}.");

        $short->refresh();
        $this->assertSame(MedicalSupplyBatch::STATUS_DISPOSED, $short->status());
        $this->assertSame(0, $short->quantity_left);
        $line = $short->movements()->latest('id')->first();
        $this->assertSame(['disposed', -5, 'Medical waste pickup'], [$line->type, $line->quantity_change, $line->note]);

        // Once is enough; and the opening stock batch never expires (no date).
        $this->actingAs($this->admin)->post(route('admin.supplies.batches.dispose', [$rabies, $short]))->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post(route('admin.supplies.batches.dispose', [$rabies, $opening]))->assertSessionHasErrors('note');
        $this->assertSame(10, $rabies->stock_quantity);
    }

    public function test_admin_adjusts_a_batch_with_a_reason_and_a_note(): void
    {
        $rabies = $this->supply('Rabies Vaccine');
        $batch = $rabies->batches()->sole();
        $url = route('admin.supplies.batches.adjust', [$rabies, $batch]);

        $this->actingAs($this->admin)->post($url, ['reason' => 'damaged', 'quantity' => 1, 'note' => '  '])
            ->assertSessionHasErrors(['note' => 'Write what happened, for the stock history.']);
        $this->actingAs($this->admin)->post($url, ['reason' => 'stolen?', 'quantity' => 1, 'note' => 'x'])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post($url, ['reason' => 'lost', 'quantity' => 11, 'note' => 'x'])
            ->assertSessionHasErrors(['quantity' => 'Only 10 left in this batch.']);
        $this->actingAs($this->admin)->post($url, ['reason' => 'lost', 'quantity' => 0, 'note' => 'x'])->assertSessionHasErrors('quantity');
        $this->actingAs($this->admin)->post($url, ['reason' => 'count_correction', 'quantity' => 10, 'note' => 'x'])
            ->assertSessionHasErrors(['quantity' => "That's already the count for this batch."]);
        $this->assertSame(10, $batch->fresh()->quantity_left);

        // Damaged: how many to take out.
        $this->actingAs($this->admin)->post($url, ['reason' => 'damaged', 'quantity' => 1, 'note' => 'Vial cracked'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Took 1 vial out of Opening stock.');
        // Count correction: what is on the shelf now, here 2 more than the system thought.
        $this->actingAs($this->admin)->post($url, ['reason' => 'count_correction', 'quantity' => 11, 'note' => 'Shelf count'])
            ->assertSessionHas('success', 'Added 2 vials to Opening stock.');

        $this->assertSame(11, $rabies->stock_quantity);
        $lines = $batch->movements()->where('type', 'adjusted')->orderBy('id')->get();
        $this->assertSame(
            [[-1, 'damaged', 'Vial cracked', $this->admin->id], [2, 'count_correction', 'Shelf count', $this->admin->id]],
            $lines->map(fn ($line) => [$line->quantity_change, $line->reason, $line->note, $line->user_id])->all(),
        );
    }

    public function test_batch_details_can_be_edited_but_not_amounts(): void
    {
        $rabies = $this->supply('Rabies Vaccine');
        $opening = $rabies->batches()->sole();
        // The migration dates it the day the database was built; fix it for this test.
        $opening->update(['received_on' => '2026-11-15']);
        $url = route('admin.supplies.batches.update', [$rabies, $opening]);

        // The opening stock's real expiration date was Dec 1: now we know its vials expired.
        $this->actingAs($this->admin)->put($url, [
            'lot_number' => 'RV-2511', 'expires_on' => '2026-12-01', 'received_on' => '2026-11-15',
            'quantity_left' => 99,
        ])->assertSessionHasNoErrors()->assertSessionHas('success', 'RV-2511 was updated.');

        $opening->refresh();
        $this->assertSame(10, $opening->quantity_left, 'Amounts are never edited here.');
        $this->assertSame(MedicalSupplyBatch::STATUS_EXPIRED, $opening->status());
        $this->assertSame(0, $rabies->stock_quantity);
        $this->assertSame(
            'Lot number: none → RV-2511; Expires: no date → Dec 1, 2026',
            $opening->movements()->where('type', 'edited')->sole()->note,
        );

        // A batch is only reached through its own supply.
        $this->actingAs($this->admin)
            ->put(route('admin.supplies.batches.update', [$this->supply('Gauze Pads'), $opening]), ['received_on' => '2026-12-01'])
            ->assertNotFound();
    }

    public function test_unit_is_locked_once_a_supply_has_batches(): void
    {
        $gauze = $this->supply('Gauze Pads');
        $form = [...$gauze->only(['name', 'description', 'category', 'reorder_level', 'unit_price']), 'unit_of_measure' => 'box'];

        $this->actingAs($this->admin)->put(route('admin.supplies.update', $gauze), $form)
            ->assertSessionHasErrors(['unit_of_measure' => "The unit can't change: this supply's batches are counted in pack."]);

        // Without batches it can still change.
        $syringe = MedicalSupply::create(['name' => 'Syringe', 'category' => 'Consumable', 'unit_of_measure' => 'pcs', 'reorder_level' => 5, 'unit_price' => 10, 'is_active' => true]);
        $this->actingAs($this->admin)
            ->put(route('admin.supplies.update', $syringe), [...$syringe->only(['name', 'description', 'category', 'reorder_level', 'unit_price']), 'unit_of_measure' => 'box'])
            ->assertSessionHasNoErrors();
    }

    public function test_view_batches_lists_batches_and_the_stock_history(): void
    {
        $rabies = $this->supply('Rabies Vaccine');
        $this->receive($rabies, ['quantity' => '6', 'expires_on' => '2026-12-20', 'lot_number' => 'RV-2606']);
        $this->receive($rabies, ['quantity' => '4', 'expires_on' => '2026-12-09', 'lot_number' => 'RV-2511']);
        $this->travelTo('2026-12-10 01:00:00'); // RV-2511 expired yesterday

        $this->actingAs($this->admin)
            ->getJson(route('admin.supplies.batches.index', $rabies))
            ->assertOk()
            ->assertJsonPath('supply.stockQuantity', 16)
            ->assertJsonPath('supply.expiredQuantity', 4)
            // The one that expires first is listed first; the next to be used is the first usable one.
            ->assertJsonPath('batches.0.label', 'RV-2511')
            ->assertJsonPath('batches.0.status', 'expired')
            ->assertJsonPath('batches.1.label', 'RV-2606')
            ->assertJsonPath('batches.1.isNext', true)
            ->assertJsonPath('batches.1.daysUntilExpiry', 10)
            ->assertJsonPath('batches.1.isExpiringSoon', true)
            ->assertJsonPath('batches.2.label', 'Opening stock')
            ->assertJsonPath('batches.2.isNext', false)
            // The opening stock, the two batches added, and the expiry (made from the date).
            ->assertJsonCount(4, 'history')
            ->assertJsonFragment(['type' => 'opening', 'change' => 10, 'by' => 'System'])
            ->assertJsonFragment(['type' => 'received', 'what' => 'Batch added', 'change' => 4, 'batch' => 'RV-2511', 'by' => $this->admin->name.' · Admin'])
            ->assertJsonFragment(['type' => 'expired', 'change' => null, 'batch' => 'RV-2511', 'date' => 'Dec 10, 2026', 'by' => 'System']);
    }

    public function test_supplies_page_shows_expiry_facts(): void
    {
        $rabies = $this->supply('Rabies Vaccine');
        $this->receive($rabies, ['quantity' => '6', 'expires_on' => '2026-12-20']);
        $this->receive($rabies, ['quantity' => '4', 'expires_on' => '2026-12-09']);
        $this->travelTo('2026-12-10 01:00:00');

        $this->actingAs($this->admin)
            ->get(route('dashboard.role', ['role' => 'admin']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('supplies.6.name', 'Rabies Vaccine')
                ->where('supplies.6.stockQuantity', 16)
                ->where('supplies.6.usableBatches', 2)
                ->where('supplies.6.nextExpiry', '2026-12-20')
                ->where('supplies.6.nextExpiryLabel', 'Dec 20, 2026')
                ->where('supplies.6.daysToNextExpiry', 10)
                ->where('supplies.6.isExpiringSoon', true)
                ->where('supplies.6.expiredQuantity', 4)
                ->where('supplies.6.hasBatches', true)
                ->where('supplyOptions.expiryRequiredCategories', MedicalSupply::EXPIRY_REQUIRED_CATEGORIES)
                ->where('supplyOptions.today', '2026-12-10')
                ->has('supplyOptions.adjustReasons', 4));
    }

    private function supply(string $name): MedicalSupply
    {
        return MedicalSupply::query()->where('name', $name)->firstOrFail();
    }

    /** @param array<string, string> $batch */
    private function receive(MedicalSupply $supply, array $batch): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.supplies.batches.store', $supply), ['received_on' => '2026-12-08', ...$batch])
            ->assertSessionHasNoErrors();
    }
}
