<?php

namespace App\Models;

use Database\Factories\PointRuleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'name',
    'rule_type',
    'minimum_value',
    'maximum_value',
    'points',
    'daily_cap',
    'priority',
    'effective_from',
    'effective_until',
    'is_active',
    'configuration',
])]
class PointRule extends Model
{
    /** @use HasFactory<PointRuleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'minimum_value' => 'integer',
            'maximum_value' => 'integer',
            'points' => 'integer',
            'daily_cap' => 'integer',
            'priority' => 'integer',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'is_active' => 'boolean',
            'configuration' => 'array',
        ];
    }
}
