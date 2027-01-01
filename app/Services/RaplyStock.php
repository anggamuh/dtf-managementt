<?php

namespace App\Services;

use InvalidArgumentException;

final class RaplyStock
{
    // Read both the canonical list and legacy price => qty maps.
    public static function layers(array $input): array
    {
        $result = [];
        foreach ($input as $key => $item) {
            $price = is_array($item) ? ($item['unit_price'] ?? $item['price'] ?? $item['harga'] ?? $key) : $key;
            $qty = is_array($item) ? ($item['quantity'] ?? $item['qty'] ?? null) : $item;
            if (!is_numeric($qty) || $qty < 0 || !is_finite((float) $qty)) {
                throw new InvalidArgumentException('Qty SO tidak valid.');
            }
            if ((float) $qty === 0.0) {
                continue;
            }
            if (!is_numeric($price) || $price <= 0 || !is_finite((float) $price)) {
                throw new InvalidArgumentException('Harga SO belum tersedia.');
            }
            $result[] = ['unit_price' => round((float) $price, 2), 'quantity' => (float) $qty];
        }
        return $result;
    }

    public static function breakdown(array $opening, array $purchases, array $ending): array
    {
        $rows = [];
        foreach (['opening' => $opening, 'bought' => $purchases, 'ending' => $ending] as $column => $items) {
            foreach (self::layers($items) as $layer) {
                $price = $layer['unit_price'];
                $key = number_format($price, 2, '.', '');
                $rows[$key] ??= ['price' => $price, 'opening' => 0, 'bought' => 0, 'ending' => 0, 'value' => 0];
                $rows[$key][$column] += $layer['quantity'];
            }
        }
        foreach ($purchases as $purchase) {
            $key = number_format($purchase['unit_price'], 2, '.', '');
            // Preserve the invoice amount when division yields a fractional price.
            $rows[$key]['value'] += $purchase['amount'] - $purchase['quantity'] * $purchase['unit_price'];
        }
        ksort($rows, SORT_NUMERIC);
        foreach ($rows as &$row) {
            $row['used'] = round($row['opening'] + $row['bought'] - $row['ending'], 6);
            if ($row['used'] < 0) {
                throw new InvalidArgumentException('SO melebihi persediaan pada harga Rp'.number_format($row['price'], 2, ',', '.'));
            }
            $row['value'] += $row['used'] * $row['price'];
            $row['balance'] = $row['ending'] * $row['price'];
        }
        return array_values($rows);
    }
}
