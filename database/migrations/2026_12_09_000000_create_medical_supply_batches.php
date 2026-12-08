<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Supply batches: stock is never typed in, it is the total of each supply's usable batches.
 *  - medical_supply_batches: one row per delivery, with its own amount left and expiration date.
 *    Usable = not disposed and not past its expiration date.
 *  - medical_supply_stock_movements: the stock history. Every change to a batch (received, used
 *    on a medical record, returned, adjusted, disposed, details edited) adds a row; rows are
 *    never changed or deleted.
 *  - medical_supplies.stock_quantity is removed. Each supply's current stock first becomes an
 *    "Opening stock" batch (with no expiration date, since we don't know it), so nothing is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_supply_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_supply_id')->constrained('medical_supplies')->restrictOnDelete();
            $table->string('lot_number', 50)->nullable(); // from the supplier's label
            $table->integer('quantity_received');
            $table->integer('quantity_left');
            $table->date('expires_on')->nullable(); // null: doesn't expire, or not known yet
            $table->date('received_on');
            $table->string('notes', 255)->nullable();
            $table->boolean('is_opening_stock')->default(false);
            $table->timestamp('disposed_at')->nullable();
            $table->timestamps();

            $table->index(['medical_supply_id', 'expires_on']);
        });

        Schema::create('medical_supply_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_supply_id')->constrained('medical_supplies')->restrictOnDelete();
            $table->foreignId('medical_supply_batch_id')->constrained('medical_supply_batches')->restrictOnDelete();
            $table->string('type', 20); // one of the SupplyStockMovement::TYPE_ constants
            $table->integer('quantity_change'); // + into the batch, - out of it, 0 for a details edit
            $table->string('reason', 30)->nullable(); // adjustments only: a SupplyStockMovement::REASONS key
            $table->string('note', 255)->nullable();
            $table->foreignId('medical_record_id')->nullable()->constrained('medical_records')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete(); // null: the system
            $table->timestamp('created_at')->useCurrent();

            $table->index(['medical_supply_id', 'created_at']);
            $table->index(['medical_record_id', 'medical_supply_id']);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach (['medical_supply_batches', 'medical_supply_stock_movements'] as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            }
        }

        $this->moveStockIntoOpeningBatches();

        Schema::table('medical_supplies', function (Blueprint $table): void {
            $table->dropColumn('stock_quantity');
        });
    }

    public function down(): void
    {
        Schema::table('medical_supplies', function (Blueprint $table): void {
            $table->integer('stock_quantity')->default(0);
        });

        // Put each supply's remaining stock (everything not disposed) back into the single number.
        $totals = DB::table('medical_supply_batches')
            ->whereNull('disposed_at')
            ->groupBy('medical_supply_id')
            ->select(['medical_supply_id', DB::raw('SUM(quantity_left) AS total')])
            ->get();

        foreach ($totals as $row) {
            DB::table('medical_supplies')->where('id', $row->medical_supply_id)->update(['stock_quantity' => (int) $row->total]);
        }

        Schema::dropIfExists('medical_supply_stock_movements');
        Schema::dropIfExists('medical_supply_batches');
    }

    /**
     * One "Opening stock" batch per supply. It also "received" what open and past medical
     * records already used, and those uses are logged against it, so a vet who lowers an
     * amount later gives it back to this batch.
     */
    private function moveStockIntoOpeningBatches(): void
    {
        $now = now();

        foreach (DB::table('medical_supplies')->orderBy('id')->get(['id', 'stock_quantity', 'created_at']) as $supply) {
            $uses = DB::table('medical_record_supplies')
                ->where('medical_supply_id', $supply->id)
                ->orderBy('id')
                ->get(['medical_record_id', 'quantity', 'created_at']);
            $inStock = max(0, (int) $supply->stock_quantity);
            $used = (int) $uses->sum('quantity');

            if ($inStock === 0 && $used === 0) {
                continue;
            }

            $since = $supply->created_at ?? $now;
            $batchId = DB::table('medical_supply_batches')->insertGetId([
                'medical_supply_id' => $supply->id,
                'quantity_received' => $inStock + $used,
                'quantity_left' => $inStock,
                'expires_on' => null,
                'received_on' => Carbon::parse($since)->toDateString(),
                'is_opening_stock' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $history = [[
                'medical_supply_id' => $supply->id,
                'medical_supply_batch_id' => $batchId,
                'type' => 'opening',
                'quantity_change' => $inStock + $used,
                'medical_record_id' => null,
                'created_at' => $since,
            ]];

            foreach ($uses as $use) {
                $history[] = [
                    'medical_supply_id' => $supply->id,
                    'medical_supply_batch_id' => $batchId,
                    'type' => 'used',
                    'quantity_change' => -(int) $use->quantity,
                    'medical_record_id' => $use->medical_record_id,
                    'created_at' => $use->created_at ?? $now,
                ];
            }

            DB::table('medical_supply_stock_movements')->insert($history);
        }
    }
};
