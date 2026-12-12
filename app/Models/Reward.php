<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property CarbonImmutable|null $available_from
 * @property CarbonImmutable|null $available_until
 */
#[Fillable(['sku', 'name', 'description', 'points_cost', 'stock_quantity', 'is_active', 'available_from', 'available_until'])]
class Reward extends Model
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['available_from' => 'immutable_datetime', 'available_until' => 'immutable_datetime', 'is_active' => 'boolean'];
    }
}
