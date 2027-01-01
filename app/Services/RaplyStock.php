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
            // Hosting stores prices in hundredths of a rupiah (p48500000 = Rp485.000).
            if ($price === 'other') {
                throw new InvalidArgumentException('Qty SO “other” belum punya harga. Periksa dan alokasikan sisa per harga.');
            }
            if (is_string($price) && preg_match('/^p([0-9]+)$/D', $price, $match)) {
                $price = (float) $match[1] / 100;
            }
            if (!is_numeric($price) || $price <= 0 || !is_finite((float) $price)) {
                throw new InvalidArgumentException('Harga SO belum tersedia.');
            }
            $result[] = ['unit_price' => round((float) $price, 2), 'quantity' => (float) $qty];
        }
        return $result;
    }

    // Keep the existing hosting format so the previous SO form can read saved quantities.
    public static function toPriceMap(array $layers): array
    {
        $map = ['other' => 0];
        foreach (self::layers($layers) as $layer) {
            $key = 'p'.number_format($layer['unit_price'] * 100, 0, '.', '');
            $map[$key] = round(($map[$key] ?? 0) + $layer['quantity'], 2);
        }
        return $map;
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
