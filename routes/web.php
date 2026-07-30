<?php

use App\Models\Employee;
use App\Models\AdHocDayOffRequest;
use App\Models\RecurringDayOffRule;
use Illuminate\Http\Request;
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

Route::post('/employees', function (Request $request) {
    abort_unless($request->user()?->employee_type === 'manager', 403);

    Employee::create($request->validate([
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:employees,email'],
        'password' => ['required', 'string'],
        'employee_type' => ['required', 'in:manager,full_time,part_time'],
    ]));

    return back();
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
            $validator->errors()->add('date', '已有待審核或已核准的臨時公休。');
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

    if ($dayOffRequest->status !== 'pending') {
        abort(422);
    }

    $dayOffRequest->update([
        'status' => $status,
        'reviewed_by_employee_id' => $request->user()->id,
        'reviewed_at' => now(),
    ]);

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

Route::get('/my-schedule', function () {
    return Inertia::render('MySchedule', [
        'message' => '尚無已發布班表',
    ]);
})->middleware('auth');
