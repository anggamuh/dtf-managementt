<?php

namespace Tests\Unit;

use App\Services\RaplyStock;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RaplyStockTest extends TestCase
{
    public function test_pet_film_carries_opening_only_price_and_actual_balance(): void
    {
        $opening = RaplyStock::layers(['p48500000' => 4, 'other' => 0]);
        $bought = [
            ['unit_price' => 475000, 'quantity' => 2, 'amount' => 950000],
            ['unit_price' => 480000, 'quantity' => 110, 'amount' => 52800000],
            ['unit_price' => 490000, 'quantity' => 80, 'amount' => 39200000],
        ];
        $ending = ['p47500000' => 2, 'p48000000' => 17.5, 'p49000000' => 0, 'other' => 0];
        $rows = RaplyStock::breakdown($opening, $bought, $ending);
        $this->assertEquals([0, 92.5, 4, 80], array_column($rows, 'used'));
        $this->assertEquals(85540000, array_sum(array_column($rows, 'value')));
        $this->assertEquals(9350000, array_sum(array_column($rows, 'balance')));
        $next = RaplyStock::breakdown(RaplyStock::layers($ending), [], []);
        $this->assertEquals([2, 17.5], array_column($next, 'opening'));
        $this->assertEquals(9350000, array_sum(array_column($next, 'value')));
    }

    public function test_hosting_map_round_trip_with_fractional_prices(): void
    {
        $layers = RaplyStock::layers(['p12345' => 2.25, 'other' => 0]);
        $this->assertEquals(123.45, $layers[0]['unit_price']);
        $this->assertEquals(['p12345' => 2.25, 'other' => 0], RaplyStock::toPriceMap($layers));
        $this->assertEquals([], RaplyStock::layers(RaplyStock::toPriceMap([])));
    }

    public function test_unpriced_stock_cannot_be_silently_ignored(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RaplyStock::layers(['p48500000' => 4, 'other' => 0.5]);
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
