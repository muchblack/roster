<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['requesting_employee_id', 'source_shift_id', 'mode', 'target_shift_id', 'target_date', 'target_slot', 'status', 'reviewed_by_employee_id', 'reviewed_at'])]
class ShiftSwapRequest extends Model
{
    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function sourceShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'source_shift_id');
    }

    public function targetShift(): BelongsTo
    {
        return $this->belongsTo(Shift::class, 'target_shift_id');
    }
}
