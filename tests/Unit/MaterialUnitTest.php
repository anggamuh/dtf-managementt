<?php

namespace Tests\Unit;

use App\Models\Material;
use Tests\TestCase;

class MaterialUnitTest extends TestCase
{
    public function test_old_units_are_overridden_only_for_known_materials(): void
    {
        foreach ([
            'Cleaner' => 'LITER', 'HEAD CLEANER' => 'LITER',
            'tinta cmyk' => 'LITER', 'TINTA PUTIH' => 'LITER',
            'POWDER' => 'KG', 'Powder Cristal' => 'KG',
            'PET FILM' => 'ROLL', 'pet-film' => 'ROLL', 'PetFilm' => 'ROLL',
            'KARPET' => 'pcs', 'ONGKIR INNOLITE' => 'pcs',
        ] as $name => $expected) {
            $material = new Material;
            $material->setRawAttributes(['name' => $name, 'unit' => 'pcs', 'stock' => '19.50']);
            $this->assertSame($expected, $material->unit);
            $this->assertSame($expected, $material->toArray()['unit']);
            $this->assertSame('19.50', $material->stock);
        }
    }
}
