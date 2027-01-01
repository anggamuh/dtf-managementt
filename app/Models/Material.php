<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    public const FIXED_UNITS = [
        'CLEANER' => 'LITER',
        'TINTA' => 'LITER',
        'POWDER' => 'KG',
        'PET' => 'ROLL',
        'PETFILM' => 'ROLL',
    ];

    public static function fixedUnit(?string $name): ?string
    {
        $words = preg_split('/[^A-Z0-9]+/', strtoupper($name ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($words as $word) {
            if (isset(self::FIXED_UNITS[$word])) {
                return self::FIXED_UNITS[$word];
            }
        }

        return null;
    }

    // Apply the same unit to historical records without rewriting quantities.
    public function getUnitAttribute(?string $value): ?string
    {
        return self::fixedUnit($this->attributes['name'] ?? null) ?? $value;
    }

    protected static function booted(): void
    {
        static::saving(function (self $material): void {
            $unit = self::fixedUnit($material->name);
            if ($unit !== null) {
                $material->unit = $unit;
            }
        });
    }

    protected $fillable = [
        'branch_id',
        'machine_id',
        'name',
        'unit',
        'stock',
        'minimum_stock',
        'price',
        'price_pet_1',
        'price_pet_2',
        'price_pet_3',
        'price_pet_4',
        'supplier',
        'is_active',
    ];

    protected $casts = [
        'stock' => 'decimal:2',
        'minimum_stock' => 'decimal:2',
        'price' => 'decimal:2',
        'price_pet_1' => 'decimal:2',
        'price_pet_2' => 'decimal:2',
        'price_pet_3' => 'decimal:2',
        'price_pet_4' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->machine
            ? "{$this->name} ({$this->machine->head_count} Head)"
            : $this->name;
    }

    public function movements(): HasMany
    {
        return $this->hasMany(MaterialMovement::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function closingMaterials(): HasMany
    {
        return $this->hasMany(ClosingMaterial::class);
    }
}
