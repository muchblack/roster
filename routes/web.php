<?php

use App\Models\Employee;
use App\Models\ConflictPair;
use App\Models\AdHocDayOffRequest;
use App\Models\RecurringDayOffRule;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftSwapRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Login');
});

Route::get('/login', function () {
    return Inertia::render('Login');
})->name('login');

Route::get('/employees', function (Request $request) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    return Inertia::render('Employees', [
        'employees' => Employee::orderBy('id')->get(['id', 'name', 'email', 'employee_type']),
    ]);
})->middleware('auth');

Route::post('/employees', function (Request $request) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    Employee::create($request->validate([
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:employees,email'],
        'password' => ['required', 'string'],
        'employee_type' => ['required', 'in:manager,full_time,part_time'],
    ], [
        'email.unique' => '此 Email 已被使用。',
    ]));

    return back();
})->middleware('auth');

Route::get('/conflict-pairs', function (Request $request) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    return Inertia::render('ConflictPairs', [
        'conflictPairs' => ConflictPair::query()
            ->join('employees as employee_a', 'employee_a.id', '=', 'conflict_pairs.employee_a_id')
            ->join('employees as employee_b', 'employee_b.id', '=', 'conflict_pairs.employee_b_id')
            ->orderBy('conflict_pairs.id')
            ->get([
                'conflict_pairs.id',
                'conflict_pairs.employee_a_id',
                'employee_a.name as employee_a_name',
                'conflict_pairs.employee_b_id',
                'employee_b.name as employee_b_name',
            ]),
        'employees' => Employee::orderBy('id')->get(['id', 'name', 'employee_type']),
    ]);
})->middleware('auth');

Route::post('/day-offs/recurring', function (Request $request) {
    RecurringDayOffRule::create([
        'employee_id' => $request->user()->id,
        ...$request->validate([
            'mode' => ['required', Rule::in(['weekly', 'monthly'])],
            'weekday' => ['required_if:mode,weekly', 'prohibited_if:mode,monthly', 'integer', 'between:1,7'],
            'day_of_month' => ['required_if:mode,monthly', 'prohibited_if:mode,weekly', 'integer', 'between:1,31'],
        ]),
    ]);

    return back();
})->middleware('auth');

Route::delete('/day-offs/recurring/{rule}', function (Request $request, RecurringDayOffRule $rule) {
    abort_unless($rule->employee_id === $request->user()->id, 403);

    $rule->delete();

    return back();
})->middleware('auth');

$pendingReviews = function (Request $request) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $shiftSwapRequests = ShiftSwapRequest::with(['sourceShift:id,date,slot', 'targetShift:id,date,slot'])
        ->where('status', 'pending')
        ->orderBy('id')
        ->get();
    $requestingEmployeeNames = Employee::whereKey($shiftSwapRequests->pluck('requesting_employee_id'))
        ->pluck('name', 'id');

    return Inertia::render('PendingReviews', [
        'adHocDayOffRequests' => AdHocDayOffRequest::query()
            ->join('employees', 'employees.id', '=', 'ad_hoc_day_off_requests.employee_id')
            ->where('ad_hoc_day_off_requests.status', 'pending')
            ->orderBy('ad_hoc_day_off_requests.date')
            ->get([
                'ad_hoc_day_off_requests.id',
                'ad_hoc_day_off_requests.employee_id',
                'employees.name as employee_name',
                'ad_hoc_day_off_requests.date',
            ]),
        'shiftSwapRequests' => $shiftSwapRequests
            ->map(fn (ShiftSwapRequest $swapRequest) => [
                'id' => $swapRequest->id,
                'mode' => $swapRequest->mode,
                'requesting_employee_name' => $requestingEmployeeNames[$swapRequest->requesting_employee_id] ?? '',
                'source' => [
                    'date' => $swapRequest->sourceShift->date,
                    'slot' => $swapRequest->sourceShift->slot,
                ],
                'target' => [
                    'date' => $swapRequest->mode === 'swap' ? $swapRequest->targetShift->date : $swapRequest->target_date,
                    'slot' => $swapRequest->mode === 'swap' ? $swapRequest->targetShift->slot : $swapRequest->target_slot,
                ],
            ])
            ->values(),
    ]);
};

Route::get('/day-offs/ad-hoc', $pendingReviews)->middleware('auth');
Route::get('/shift-swaps', $pendingReviews)->middleware('auth');

$dayOffWarnings = function (Employee $employee, string $date): array {
    $warnings = [];
    $day = CarbonImmutable::parse($date);

    $recurringHit = RecurringDayOffRule::where('employee_id', $employee->id)
        ->where(function ($query) use ($day) {
            $query->where(function ($query) use ($day) {
                $query->where('mode', 'weekly')->where('weekday', $day->dayOfWeekIso);
            })->orWhere(function ($query) use ($day) {
                $query->where('mode', 'monthly')->where(function ($query) use ($day) {
                    $query->where('day_of_month', $day->day);

                    if ($day->isSameDay($day->endOfMonth())) {
                        $query->orWhere('day_of_month', '>', $day->day);
                    }
                });
            });
        })
        ->exists();

    if ($recurringHit) {
        $warnings[] = '員工該日有固定請假。';
    }

    if (AdHocDayOffRequest::where('employee_id', $employee->id)->whereDate('date', $date)->where('status', 'approved')->exists()) {
        $warnings[] = '員工該日有已核准臨時請假。';
    }

    return $warnings;
};

$conflictWarnings = function (Employee $employee, string $date, string $slot): array {
    $conflictIds = ConflictPair::where('employee_a_id', $employee->id)
        ->pluck('employee_b_id')
        ->merge(ConflictPair::where('employee_b_id', $employee->id)->pluck('employee_a_id'));

    if ($conflictIds->isEmpty()) {
        return [];
    }

    $hit = Shift::whereIn('employee_id', $conflictIds)
        ->whereDate('date', $date)
        ->where('slot', $slot)
        ->exists();

    return $hit ? ['員工該班次有排班衝突。'] : [];
};

$shiftWarnings = function (Employee $employee, string $date, string $slot) use ($dayOffWarnings, $conflictWarnings): array {
    $warnings = [
        ...$dayOffWarnings($employee, $date),
        ...$conflictWarnings($employee, $date, $slot),
    ];

    if ($employee->employee_type === 'part_time' && Shift::where('employee_id', $employee->id)->whereDate('date', $date)->count() > 1) {
        $warnings[] = '兼職員工同日早班與晚班皆已指派。';
    }

    return $warnings;
};

$autoScheduleDayOffHit = function (Employee $employee, CarbonImmutable $day): bool {
    return RecurringDayOffRule::where('employee_id', $employee->id)
        ->where(function ($query) use ($day) {
            $query->where(function ($query) use ($day) {
                $query->where('mode', 'weekly')->where('weekday', $day->dayOfWeekIso);
            })->orWhere(function ($query) use ($day) {
                $query->where('mode', 'monthly')->where(function ($query) use ($day) {
                    $query->where('day_of_month', $day->day);

                    if ($day->isSameDay($day->endOfMonth())) {
                        $query->orWhere('day_of_month', '>', $day->day);
                    }
                });
            });
        })
        ->exists()
        || AdHocDayOffRequest::where('employee_id', $employee->id)
            ->whereDate('date', $day->toDateString())
            ->where('status', 'approved')
            ->exists();
};

$autoScheduleConflictHit = function (Employee $employee, CarbonImmutable $day, string $slot): bool {
    $conflictIds = ConflictPair::where('employee_a_id', $employee->id)
        ->pluck('employee_b_id')
        ->merge(ConflictPair::where('employee_b_id', $employee->id)->pluck('employee_a_id'));

    return $conflictIds->isNotEmpty()
        && Shift::whereIn('employee_id', $conflictIds)
            ->whereDate('date', $day->toDateString())
            ->where('slot', $slot)
            ->exists();
};

Route::post('/schedules/{month}/shifts', function (Request $request, string $month) use ($shiftWarnings) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $validator = Validator::make($request->all(), [
        'date' => ['required', 'date'],
        'slot' => ['required', Rule::in(['morning', 'evening'])],
        'employee_id' => ['required', 'exists:employees,id'],
    ]);

    $validator->after(function ($validator) use ($request, $month) {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (! str_starts_with($request->date('date')->toDateString(), $month.'-')) {
            $validator->errors()->add('date', '日期必須在班表月份內。');
        }

        if (Shift::where('employee_id', $request->employee_id)->whereDate('date', $request->date('date'))->where('slot', $request->slot)->exists()) {
            $validator->errors()->add('slot', '員工已被指派到該日該班次。');
        }
    });

    $data = $validator->validate();
    $employee = Employee::findOrFail($data['employee_id']);
    $schedule = Schedule::firstOrCreate(['month' => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString()], ['status' => 'draft']);

    Shift::create([
        'schedule_id' => $schedule->id,
        'employee_id' => $employee->id,
        'date' => $request->date('date')->toDateString(),
        'slot' => $data['slot'],
    ]);

    $date = $request->date('date')->toDateString();
    $warnings = $shiftWarnings($employee, $date, $data['slot']);

    return back()->with($warnings === [] ? [] : ['warning' => $warnings]);
})->middleware('auth');

Route::delete('/schedules/{month}/shifts/{shift}', function (Request $request, string $month, Shift $shift) {
    abort_unless($request->user()?->employee_type === 'manager', 403);
    abort_unless($shift->schedule?->month === CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString(), 404);

    $shift->delete();

    return back();
})->middleware('auth');

Route::delete('/schedules/{month}/shifts', function (Request $request, string $month) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $validator = Validator::make(['month' => $month], [
        'month' => ['required', 'date_format:Y-m'],
    ]);

    $validator->after(function ($validator) use ($month) {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (Schedule::where('month', CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString())->where('status', 'published')->exists()) {
            $validator->errors()->add('schedule', '已發布班表不可清除，請重新確認。');
        }
    });

    $validator->validate();

    $schedule = Schedule::firstOrCreate(['month' => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString()], ['status' => 'draft']);
    $schedule->shifts()->delete();

    return back();
})->middleware('auth');

Route::get('/schedules/{month}', function (Request $request, string $month) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $schedule = Schedule::firstOrCreate(['month' => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString()], ['status' => 'draft']);
    $shifts = $schedule->shifts()
        ->with('employee:id,name,email,employee_type')
        ->orderBy('date')
        ->orderBy('slot')
        ->get()
        ->map(fn (Shift $shift) => [
            'id' => $shift->id,
            'employee_id' => $shift->employee_id,
            'employee_name' => $shift->employee->name,
            'date' => $shift->date,
            'slot' => $shift->slot,
        ])
        ->values();

    return Inertia::render('Schedule', [
        'schedule' => ['month' => $schedule->month, 'status' => $schedule->status],
        'employees' => Employee::orderBy('id')->get(['id', 'name', 'employee_type']),
        'shifts' => $shifts,
    ]);
})->middleware('auth');

Route::post('/schedules/{month}/publish', function (Request $request, string $month) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $schedule = Schedule::firstOrCreate(['month' => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString()], ['status' => 'draft']);

    if ($schedule->status !== 'published') {
        $schedule->update(['status' => 'published', 'published_at' => now()]);
    }

    return back();
})->middleware('auth');

Route::get('/schedules/{month}/export', function (Request $request, string $month) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    Validator::make(['month' => $month], [
        'month' => ['required', 'date_format:Y-m'],
    ])->validate();

    $schedule = Schedule::where('month', CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString())
        ->where('status', 'published')
        ->firstOrFail();

    return response()->streamDownload(function () use ($schedule) {
        $output = fopen('php://output', 'w');
        fputcsv($output, ['員工姓名', '日期', '班次']);

        $schedule->shifts()
            ->with('employee:id,name')
            ->join('employees', 'employees.id', '=', 'shifts.employee_id')
            ->orderBy('shifts.date')
            ->orderByRaw("case shifts.slot when 'morning' then 0 else 1 end")
            ->orderBy('employees.name')
            ->select('shifts.*')
            ->get()
            ->each(fn (Shift $shift) => fputcsv($output, [
                $shift->employee->name,
                $shift->date,
                $shift->slot === 'morning' ? '早班' : '晚班',
            ]));
    }, "schedule-{$month}.csv", ['Content-Type' => 'text/csv']);
})->middleware('auth');

Route::post('/schedules/{month}/auto-suggest', function (Request $request, string $month) use ($autoScheduleDayOffHit, $autoScheduleConflictHit) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    Validator::make(['month' => $month], [
        'month' => ['required', 'date_format:Y-m'],
    ])->validate();

    $validator = Validator::make($request->all(), [
        'minimum_headcount' => ['required', 'integer', 'between:1,20'],
        'minimum_headcount_weight' => ['required', 'integer', 'between:0,100'],
        'fair_distribution_weight' => ['required', 'integer', 'between:0,100'],
        'minimum_monthly_shifts' => ['required', 'integer', 'between:0,62'],
        'minimum_shifts_weight' => ['required', 'integer', 'between:0,100'],
    ], [
        'minimum_monthly_shifts.required' => '最低工作班次為必填。',
        'minimum_monthly_shifts.integer' => '最低工作班次必須是整數。',
        'minimum_monthly_shifts.between' => '最低工作班次必須介於 0 到 62。',
        'minimum_shifts_weight.required' => '最低工作班次權重為必填。',
        'minimum_shifts_weight.integer' => '最低工作班次權重必須是整數。',
        'minimum_shifts_weight.between' => '最低工作班次權重必須介於 0 到 100。',
    ]);

    $validator->after(function ($validator) use ($month, $request) {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if ((int) $request->minimum_headcount_weight + (int) $request->fair_distribution_weight + (int) $request->minimum_shifts_weight === 0) {
            $validator->errors()->add('weights', '至少一個自動排班建議權重必須大於 0。');
        }

        if (Schedule::where('month', CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString())->where('status', 'published')->exists()) {
            $validator->errors()->add('schedule', '自動排班建議只能用於草稿班表。');
        }
    });

    $data = $validator->validate();

    $schedule = Schedule::firstOrCreate(['month' => CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->toDateString()], ['status' => 'draft']);
    $employees = Employee::orderBy('id')->get();
    $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01');
    $end = $start->endOfMonth();
    $monthlyCounts = Shift::whereBetween('date', [$start->toDateString(), $end->toDateString()])
        ->selectRaw('employee_id, count(*) as total')
        ->groupBy('employee_id')
        ->pluck('total', 'employee_id')
        ->all();
    $createdShiftCount = 0;
    $shortfalls = [];

    for ($date = $start; $date <= $end; $date = $date->addDay()) {
        foreach (['morning', 'evening'] as $slot) {
            $currentHeadcount = Shift::whereDate('date', $date->toDateString())->where('slot', $slot)->count();

            while ($currentHeadcount < (int) $data['minimum_headcount']) {
                $existingEmployeeIds = Shift::whereDate('date', $date->toDateString())
                    ->where('slot', $slot)
                    ->pluck('employee_id')
                    ->all();
                $maxMonthlyCount = max($monthlyCounts ?: [0]);

                $candidate = $employees
                    ->reject(fn (Employee $employee) => in_array($employee->id, $existingEmployeeIds, true))
                    ->map(function (Employee $employee) use ($autoScheduleConflictHit, $autoScheduleDayOffHit, $currentHeadcount, $data, $date, $maxMonthlyCount, $monthlyCounts, $slot) {
                        $fairnessScore = $maxMonthlyCount - ($monthlyCounts[$employee->id] ?? 0) + 1;
                        $shiftFloorScore = max(0, (int) $data['minimum_monthly_shifts'] - ($monthlyCounts[$employee->id] ?? 0));
                        $score = (int) $data['minimum_headcount_weight'] * max(0, (int) $data['minimum_headcount'] - $currentHeadcount)
                            + (int) $data['fair_distribution_weight'] * $fairnessScore
                            + (int) $data['minimum_shifts_weight'] * $shiftFloorScore;

                        if ($autoScheduleDayOffHit($employee, $date)) {
                            $score -= 1000;
                        }

                        if ($autoScheduleConflictHit($employee, $date, $slot)) {
                            $score -= 300;
                        }

                        if ($employee->employee_type === 'part_time' && Shift::where('employee_id', $employee->id)->whereDate('date', $date->toDateString())->exists()) {
                            $score -= 100;
                        }

                        return ['employee' => $employee, 'score' => $score, 'count' => $monthlyCounts[$employee->id] ?? 0];
                    })
                    ->sort(fn (array $a, array $b) => ($b['score'] <=> $a['score']) ?: ($a['count'] <=> $b['count']) ?: ($a['employee']->id <=> $b['employee']->id))
                    ->first();

                if (! $candidate) {
                    break;
                }

                $employee = $candidate['employee'];

                Shift::create([
                    'schedule_id' => $schedule->id,
                    'employee_id' => $employee->id,
                    'date' => $date->toDateString(),
                    'slot' => $slot,
                ]);
                $monthlyCounts[$employee->id] = ($monthlyCounts[$employee->id] ?? 0) + 1;
                $currentHeadcount++;
                $createdShiftCount++;
            }

            if ($currentHeadcount < (int) $data['minimum_headcount']) {
                $shortfalls[] = [
                    'date' => $date->toDateString(),
                    'slot' => $slot,
                    'assigned' => $currentHeadcount,
                    'minimum_headcount' => (int) $data['minimum_headcount'],
                ];
            }
        }
    }

    return back()->with('auto_schedule_summary', [
        'month' => $month,
        'created_shift_count' => $createdShiftCount,
        'shortfalls' => $shortfalls,
    ]);
})->middleware('auth');

Route::post('/shift-swaps', function (Request $request) {
    $validator = Validator::make($request->all(), [
        'mode' => ['required', Rule::in(['swap', 'reassign'])],
        'source_shift_id' => ['required', 'exists:shifts,id'],
        'target_shift_id' => ['required_if:mode,swap', 'prohibited_if:mode,reassign', 'exists:shifts,id', 'different:source_shift_id'],
        'target_date' => ['required_if:mode,reassign', 'prohibited_if:mode,swap', 'date'],
        'target_slot' => ['required_if:mode,reassign', 'prohibited_if:mode,swap', Rule::in(['morning', 'evening'])],
    ]);

    $validator->after(function ($validator) use ($request) {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $source = Shift::with('schedule')->find($request->source_shift_id);

        if ($source->schedule?->status !== 'published') {
            $validator->errors()->add('source_shift_id', '調班只能針對已發布班表。');
            return;
        }

        if (ShiftSwapRequest::where('source_shift_id', $source->id)->where('status', 'pending')->exists()) {
            $validator->errors()->add('source_shift_id', '該班次已有待審核調班。');
        }

        if ($request->mode === 'reassign' && ! str_starts_with($request->date('target_date')->toDateString(), substr($source->schedule->month, 0, 7).'-')) {
            $validator->errors()->add('target_date', '調班目標日期必須在原班表月份內。');
        }

        if ($request->mode === 'reassign' && $source->date === $request->date('target_date')->toDateString() && $source->slot === $request->target_slot) {
            $validator->errors()->add('target_slot', '調班目標不可與原班次相同。');
        }

        if ($request->mode === 'reassign' && Shift::where('employee_id', $request->user()->id)->whereDate('date', $request->date('target_date'))->where('slot', $request->target_slot)->exists()) {
            $validator->errors()->add('target_slot', '員工已被指派到該日該班次。');
        }
    });

    $data = $validator->validate();
    $source = Shift::with('schedule')->findOrFail($data['source_shift_id']);
    abort_unless($source->employee_id === $request->user()->id, 403);

    ShiftSwapRequest::create([
        'requesting_employee_id' => $request->user()->id,
        'source_shift_id' => $source->id,
        'mode' => $data['mode'],
        'target_shift_id' => $data['target_shift_id'] ?? null,
        'target_date' => isset($data['target_date']) ? $request->date('target_date')->toDateString() : null,
        'target_slot' => $data['target_slot'] ?? null,
        'status' => 'pending',
    ]);

    return back();
})->middleware('auth');

Route::post('/shift-swaps/{shiftSwapRequest}/approve', function (Request $request, ShiftSwapRequest $shiftSwapRequest) use ($shiftWarnings) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $warnings = DB::transaction(function () use ($request, $shiftSwapRequest, $shiftWarnings) {
        $shiftSwapRequest = ShiftSwapRequest::whereKey($shiftSwapRequest->id)->lockForUpdate()->firstOrFail();

        if ($shiftSwapRequest->status !== 'pending') {
            abort(422);
        }

        $warnings = [];

        if ($shiftSwapRequest->mode === 'swap') {
            $source = $shiftSwapRequest->sourceShift;
            $target = $shiftSwapRequest->targetShift;
            $sourceEmployeeId = $source->employee_id;

            $source->update(['employee_id' => $target->employee_id]);
            $target->update(['employee_id' => $sourceEmployeeId]);
            $source->refresh();
            $target->refresh();
            $warnings = [
                ...$warnings,
                ...$shiftWarnings($source->employee, $source->date, $source->slot),
                ...$shiftWarnings($target->employee, $target->date, $target->slot),
            ];
        } else {
            $source = $shiftSwapRequest->sourceShift;

            if (Shift::where('employee_id', $source->employee_id)
                ->whereDate('date', $shiftSwapRequest->target_date)
                ->where('slot', $shiftSwapRequest->target_slot)
                ->whereKeyNot($source->id)
                ->exists()) {
                abort(422);
            }

            $source->update([
                'date' => $shiftSwapRequest->target_date,
                'slot' => $shiftSwapRequest->target_slot,
            ]);
            $source->refresh();
            $warnings = [...$warnings, ...$shiftWarnings($source->employee, $source->date, $source->slot)];
        }

        $shiftSwapRequest->update([
            'status' => 'approved',
            'reviewed_by_employee_id' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return $warnings;
    });

    return back()->with($warnings === [] ? [] : ['warning' => $warnings]);
})->middleware('auth');

Route::post('/shift-swaps/{shiftSwapRequest}/reject', function (Request $request, ShiftSwapRequest $shiftSwapRequest) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    DB::transaction(function () use ($request, $shiftSwapRequest) {
        $shiftSwapRequest = ShiftSwapRequest::whereKey($shiftSwapRequest->id)->lockForUpdate()->firstOrFail();

        if ($shiftSwapRequest->status !== 'pending') {
            abort(422);
        }

        $shiftSwapRequest->update([
            'status' => 'rejected',
            'reviewed_by_employee_id' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
    });

    return back();
})->middleware('auth');

Route::post('/conflict-pairs', function (Request $request) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $validator = Validator::make($request->all(), [
        'employee_a_id' => ['required', 'exists:employees,id'],
        'employee_b_id' => ['required', 'exists:employees,id', 'different:employee_a_id'],
    ]);

    $validator->after(function ($validator) use ($request) {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $a = min($request->employee_a_id, $request->employee_b_id);
        $b = max($request->employee_a_id, $request->employee_b_id);

        if (ConflictPair::where('employee_a_id', $a)->where('employee_b_id', $b)->exists()) {
            $validator->errors()->add('employee_a_id', '排班衝突已存在。');
        }
    });

    $data = $validator->validate();

    ConflictPair::create([
        'employee_a_id' => min($data['employee_a_id'], $data['employee_b_id']),
        'employee_b_id' => max($data['employee_a_id'], $data['employee_b_id']),
    ]);

    return back();
})->middleware('auth');

Route::delete('/conflict-pairs/{conflictPair}', function (Request $request, ConflictPair $conflictPair) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    $conflictPair->delete();

    return back();
})->middleware('auth');

Route::post('/day-offs/ad-hoc', function (Request $request) {
    $validator = Validator::make($request->all(), [
        'date' => ['required', 'date', 'after_or_equal:today'],
    ]);

    $validator->after(function ($validator) use ($request) {
        if ($validator->errors()->has('date')) {
            return;
        }

        $exists = AdHocDayOffRequest::where('employee_id', $request->user()->id)
            ->whereDate('date', $request->date('date'))
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        if ($exists) {
            $validator->errors()->add('date', '已有待審核或已核准的臨時請假。');
        }
    });

    $data = $validator->validate();

    AdHocDayOffRequest::create([
        'employee_id' => $request->user()->id,
        'date' => $request->date('date')->toDateString(),
        'status' => 'pending',
    ]);

    return back();
})->middleware('auth');

$reviewAdHocDayOff = function (Request $request, AdHocDayOffRequest $dayOffRequest, string $status) {
    abort_unless($request->user()->employee_type === 'manager', 403);

    DB::transaction(function () use ($request, $dayOffRequest, $status) {
        $dayOffRequest = AdHocDayOffRequest::whereKey($dayOffRequest->id)->lockForUpdate()->firstOrFail();

        if ($dayOffRequest->status !== 'pending') {
            abort(422);
        }

        $dayOffRequest->update([
            'status' => $status,
            'reviewed_by_employee_id' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        if ($status === 'approved') {
            Shift::where('employee_id', $dayOffRequest->employee_id)
                ->whereDate('date', $dayOffRequest->date)
                ->delete();
        }
    });

    return back();
};

Route::post('/day-offs/ad-hoc/{dayOffRequest}/approve', fn (Request $request, AdHocDayOffRequest $dayOffRequest) => $reviewAdHocDayOff($request, $dayOffRequest, 'approved'))
    ->middleware('auth');

Route::post('/day-offs/ad-hoc/{dayOffRequest}/reject', fn (Request $request, AdHocDayOffRequest $dayOffRequest) => $reviewAdHocDayOff($request, $dayOffRequest, 'rejected'))
    ->middleware('auth');

Route::post('/login', function (Request $request) {
    $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required', 'string'],
    ]);

    if (! auth()->attempt($credentials)) {
        return back()->withErrors(['email' => '登入資訊不正確。']);
    }

    $request->session()->regenerate();

    return redirect('/my-schedule');
});

Route::post('/logout', function (Request $request) {
    auth()->logout();

    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/login');
})->middleware('auth');

Route::get('/my-schedule', function (Request $request) {
    $month = $request->query('month', now()->format('Y-m'));
    $shifts = Shift::query()
        ->with('employee:id,name')
        ->whereHas('schedule', fn ($query) => $query
            ->where('month', $month.'-01')
            ->where('status', 'published'))
        ->orderBy('date')
        ->orderBy('slot')
        ->get(['id', 'employee_id', 'date', 'slot'])
        ->map(fn (Shift $shift) => [
            'id' => $shift->id,
            'employee_id' => $shift->employee_id,
            'employee_name' => $shift->employee->name,
            'date' => $shift->date,
            'slot' => $shift->slot,
        ])
        ->values();

    return Inertia::render('MySchedule', [
        'message' => $shifts->isEmpty() ? '尚無已發布班表' : null,
        'month' => $month,
        'shifts' => $shifts,
    ]);
})->middleware('auth');
