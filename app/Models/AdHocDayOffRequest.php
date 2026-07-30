<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['employee_id', 'date', 'status', 'reviewed_by_employee_id', 'reviewed_at'])]
class AdHocDayOffRequest extends Model
{
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }
}
