<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['employee_a_id', 'employee_b_id'])]
class ConflictPair extends Model
{
}
