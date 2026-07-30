<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['employee_id', 'mode', 'weekday', 'day_of_month'])]
class RecurringDayOffRule extends Model
{
    public function dateForMonth(int $year, int $month): ?string
    {
        if ($this->mode !== 'monthly') {
            return null;
        }

        $lastDay = CarbonImmutable::create($year, $month, 1)->endOfMonth()->day;

        return CarbonImmutable::create($year, $month, min($this->day_of_month, $lastDay))->toDateString();
    }
}
