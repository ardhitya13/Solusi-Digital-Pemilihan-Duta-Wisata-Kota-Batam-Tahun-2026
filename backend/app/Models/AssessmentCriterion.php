<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentCriterion extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['criterion_weight' => 'decimal:2', 'sort_order' => 'integer'];
    }
}
