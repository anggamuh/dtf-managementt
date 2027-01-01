<?php

namespace Tests\Unit;

use App\Models\Closing;
use App\Services\ClosingService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Tests\TestCase;

class DraftClosingTest extends TestCase
{
    public function test_draft_follows_current_expenses_and_keeps_stock(): void
    {
        $service = new class extends ClosingService {
            public function calculateHasilCetak(int $branchId, Carbon $start, Carbon $end): float
            {
                return 100;
            }

            public function visible(Collection $rows): Collection
            {
                return $this->visibleDraftRows($rows);
            }
        };
        $empty = ['stock_awal' => 0, 'stock_akhir' => 0, 'incoming_quantity' => 0, 'purchase_value' => 0];
        $rows = $service->visible(collect([
            ['id' => 1] + $empty,
            ['id' => 2, 'stock_awal' => 4] + $empty,
            ['id' => 3, 'stock_akhir' => 2] + $empty,
            ['id' => 4, 'incoming_quantity' => 1] + $empty,
        ]));
        $this->assertSame([2, 3, 4], $rows->pluck('id')->all());

        $closing = new Closing(['branch_id' => 1, 'month' => 12, 'year' => 2026, 'is_locked' => false]);
        $start = Carbon::parse('2026-12-01');
        $end = $start->copy()->endOfMonth();
        $report = fn ($expenses) => $service->buildHppRows(1, $start, $end, $closing, collect(), collect($expenses));
        $data = $report([
            ['category' => 'Lainnya', 'amount' => 120000],
            ['category' => 'Sparepart', 'amount' => 30000],
            ['category' => 'Bahan Baku', 'amount' => 40000],
        ]);
        $this->assertEquals(120000, $closing->lain_lain);
        $this->assertEquals(150000, $data['totalHpp']);
        $this->assertEquals(1500, $data['totalRpMeter']);
        $this->assertEquals(50000, $report([['category' => 'Gaji', 'amount' => 50000]])['totalHpp']);
        $this->assertEquals(0, $closing->lain_lain);
        $closing->is_locked = true;
        $this->assertEquals(50000, $report([])['totalHpp']);
        $closing->is_locked = false;
        $this->assertEquals(0, $report([])['totalHpp']);
    }
}
