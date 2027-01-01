<?php

namespace App\Services;

use App\Models\Closing;
use App\Models\Expense;
use App\Models\Material;
use Illuminate\Support\Facades\DB;

class MaterialPurchaseService
{
    public function sync(Expense $expense, string $action = 'Pembelian'): void
    {
        if (! $expense->isMaterialPurchase()) {
            $this->remove($expense);

            return;
        }

        DB::transaction(function () use ($expense, $action) {
            $material = Material::query()
                ->whereKey($expense->material_id)
                ->where('branch_id', $expense->branch_id)
                ->lockForUpdate()
                ->with('machine')
                ->firstOrFail();

            $movement = $material->movements()
                ->where('expense_id', $expense->id)
                ->first();

            $previousQuantity = (float) ($movement?->quantity ?? 0);

            // Kembalikan stok ke kondisi sebelum pembelian ini
            $stockBeforePurchase = (float) $material->stock - $previousQuantity;

            $incomingQuantity = (float) $expense->quantity;

            // Catat/update pergerakan pembelian
            $material->movements()->updateOrCreate(
                ['expense_id' => $expense->id],
                [
                    'date' => $expense->date,
                    'type' => 'purchase',
                    'quantity' => $incomingQuantity,
                    'note' => "{$action} {$material->display_name}",
                ],
            );

            // Harga material TIDAK diubah.
            // Material.price adalah harga standar/master.

            $newStock = $stockBeforePurchase + $incomingQuantity;

            $material->update([
                'stock' => $newStock,
            ]);

            // Purchases may introduce a material after the draft was generated.
            $date = $expense->date;
            Closing::query()->where('branch_id', $expense->branch_id)
                ->where('is_locked', false)
                ->where(function ($period) use ($date) {
                    $period->where(function ($range) use ($date) {
                        $range->whereDate('period_start', '<=', $date)
                            ->whereDate('period_end', '>=', $date);
                    })->orWhere(function ($month) use ($date) {
                        $month->whereNull('period_start')->where('year', $date->year)
                            ->where('month', $date->month);
                    });
                })
                ->whereDoesntHave('materials', fn ($query) => $query->where('material_id', $material->id))
                ->get()->each(function ($draft) use ($material, $stockBeforePurchase) {
                    $start = $draft->period_start ?? \Carbon\Carbon::create($draft->year, $draft->month, 1);
                    $previous = Closing::where('branch_id', $draft->branch_id)
                        ->whereDate('period_end', '<', $start)->orderByDesc('period_end')->first();
                    $opening = $previous
                        ? (float) $previous->materials()->where('material_id', $material->id)->value('stock_akhir')
                        : $stockBeforePurchase;
                    $draft->materials()->firstOrCreate(['material_id' => $material->id], [
                        'stock_awal' => $opening, 'stock_akhir' => $opening,
                        'harga_komponen' => 0, 'qty' => 0, 'pembelian' => 0,
                    ]);
                });
        });
    }

    public function remove(Expense $expense): void
    {
        $movement = $expense->material?->movements()
            ->where('expense_id', $expense->id)
            ->first();

        if (! $movement) {
            return;
        }

        DB::transaction(function () use ($movement) {
            $material = Material::query()
                ->lockForUpdate()
                ->findOrFail($movement->material_id);

            $material->update([
                'stock' => (float) $material->stock - (float) $movement->quantity,
            ]);

            $movement->delete();
        });
    }
}
