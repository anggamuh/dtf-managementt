<?php

namespace Tests\Unit;

use App\Services\RaplyStock;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RaplyStockTest extends TestCase
{
    public function test_pet_film_carries_opening_only_price_and_actual_balance(): void
    {
        $opening = [['unit_price' => 485000, 'quantity' => 4]];
        $bought = [
            ['unit_price' => 475000, 'quantity' => 2, 'amount' => 950000],
            ['unit_price' => 480000, 'quantity' => 110, 'amount' => 52800000],
            ['unit_price' => 490000, 'quantity' => 80, 'amount' => 39200000],
        ];
        $ending = [475000 => 2, 480000 => 17.5, 490000 => 0];
        $rows = RaplyStock::breakdown($opening, $bought, $ending);
        $this->assertEquals([0, 92.5, 4, 80], array_column($rows, 'used'));
        $this->assertEquals(85540000, array_sum(array_column($rows, 'value')));
        $this->assertEquals(9350000, array_sum(array_column($rows, 'balance')));
        $next = RaplyStock::breakdown(RaplyStock::layers($ending), [], []);
        $this->assertEquals([2, 17.5], array_column($next, 'opening'));
        $this->assertEquals(9350000, array_sum(array_column($next, 'value')));
    }

    public function test_empty_so_consumes_all_and_keeps_invoice_precision(): void
    {
        $rows = RaplyStock::breakdown([], [['unit_price' => 33.33, 'quantity' => 3, 'amount' => 100]], []);
        $this->assertEqualsWithDelta(100, $rows[0]['value'], 0.0001);
    }

    public function test_cannot_borrow_stock_from_a_different_price(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RaplyStock::breakdown([475000 => 2, 480000 => 10], [], [475000 => 3]);
    }
}
