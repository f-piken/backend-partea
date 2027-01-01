<?php

namespace App\Observers;

use App\Models\Inventory;
use App\Models\Stock;
use App\Models\StockDetail;
use Illuminate\Support\Facades\DB;

class InventoryObserver
{
    public function updating(Inventory $inventory): void
    {
        $inventory->setRelation('_previousStockItem', StockDetail::where('inventory_id', $inventory->id)->first()?->stockItem);
    }

    public function saved(Inventory $inventory): void
    {
        DB::transaction(function () use ($inventory) {
            $stock = Stock::firstOrCreate(
                ['name' => $inventory->name, 'category' => $inventory->category, 'unit' => $inventory->unit],
                ['total_stock' => 0, 'min' => $inventory->min, 'step' => $inventory->step, 'price' => $inventory->price]
            );
            $stock->fill(['min' => $inventory->min, 'step' => $inventory->step, 'price' => $inventory->price])->save();
            StockDetail::updateOrCreate(
                ['inventory_id' => $inventory->id],
                ['stock_id' => $stock->id, 'outlet' => $inventory->outlet, 'stock' => $inventory->stock]
            );
            $this->recalculate($stock);
            $previousStock = $inventory->getRelation('_previousStockItem');
            if ($previousStock && $previousStock->id !== $stock->id) {
                $this->recalculate($previousStock);
                if (!$previousStock->details()->exists()) $previousStock->delete();
            }
        });
    }

    public function deleted(Inventory $inventory): void
    {
        $detail = StockDetail::where('inventory_id', $inventory->id)->first();
        if (!$detail) return;
        $stock = $detail->stockItem;
        $detail->delete();
        if ($stock) {
            $this->recalculate($stock);
            if (!$stock->details()->exists()) $stock->delete();
        }
    }

    private function recalculate(Stock $stock): void
    {
        $stock->update(['total_stock' => (float) $stock->details()->sum('stock')]);
    }
}
