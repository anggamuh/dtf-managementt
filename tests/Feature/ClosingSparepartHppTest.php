<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Closing;
use App\Models\Expense;
use App\Services\ClosingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClosingSparepartHppTest extends TestCase
{
    use RefreshDatabase;

    public function test_sparepart_is_split_from_operasional_once_per_period(): void
    {
        $branch = Branch::create(['name' => 'Test', 'code' => 'TEST', 'active' => true]);
        $closing = Closing::create([
            'branch_id' => $branch->id, 'month' => 9, 'year' => 2026,
            'income' => 0, 'expense' => 50000, 'profit' => -50000,
            'remaining_material' => 0, 'hpp' => 0, 'hpp_per_meter' => 0,
            'operasional' => 50000,
        ]);
        foreach ([
            ['Sparepart', 20000, '2026-09-02'],
            ['Peralatan', 30000, '2026-09-03'],
            ['Sparepart', 40000, '2026-10-01'],
        ] as [$category, $amount, $date]) {
            Expense::create([
                'branch_id' => $branch->id, 'category' => $category, 'date' => $date,
                'description' => $category, 'amount' => $amount, 'payment_method' => 'Tunai',
            ]);
        }

        $service = $this->partialMock(ClosingService::class);
        $service->shouldReceive('calculateHasilCetak')->andReturn(100.0, 0.0);
        $start = Carbon::parse('2026-09-01');
        $end = Carbon::parse('2026-09-30');
        $hpp = $service->buildHppRows($branch->id, $start, $end, $closing, collect());
        $rows = $hpp['fixedRows']->keyBy('key');
        $this->assertSame(30000.0, $rows['operasional']['totalHarga']);
        $this->assertSame(200.0, $rows['sparepart']['rpMeter']);
        $this->assertSame(50000.0, $hpp['totalHpp']);
        $this->assertSame(500.0, $hpp['totalRpMeter']);

        $service->populateFixedCosts($closing, $start, $end);
        Expense::where('branch_id', $branch->id)->where('category', 'Sparepart')->update(['amount' => 90000]);
        $hpp = $service->buildHppRows($branch->id, $start, $end, $closing->fresh(), collect());
        $row = $hpp['fixedRows']->firstWhere('key', 'sparepart');
        $this->assertSame(20000.0, $row['totalHarga']);
        $this->assertEquals(0, $row['rpMeter']);
        $this->assertSame(50000.0, $hpp['totalHpp']);
    }
}
