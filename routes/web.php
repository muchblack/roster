<?php

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/login', function () {
    return response('Login');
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
