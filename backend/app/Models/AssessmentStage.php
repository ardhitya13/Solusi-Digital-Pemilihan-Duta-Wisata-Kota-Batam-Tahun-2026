<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentStage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['stage_weight' => 'decimal:2', 'start_at' => 'datetime', 'end_at' => 'datetime', 'locked_at' => 'datetime', 'criteria_saved_at' => 'datetime', 'config_version' => 'integer'];
    }

    public function criteria(): HasMany
    {
        return $this->hasMany(AssessmentCriterion::class)->orderBy('sort_order')->orderBy('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(JudgeAssignment::class);
    }
}
