<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property array{metric?:string,target?:int} $rule_configuration
 */
#[Fillable(['key', 'name', 'description', 'rule_configuration', 'is_active'])]
class Badge extends Model
{
    use SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rule_configuration' => 'array', 'is_active' => 'boolean'];
    }
}
