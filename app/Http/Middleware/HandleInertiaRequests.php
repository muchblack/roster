<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'employee' => $request->user()?->only('id', 'name', 'email', 'employee_type'),
            ],
            'flash' => [
                'warning' => fn () => $request->session()->get('warning'),
                'auto_schedule_summary' => fn () => $request->session()->get('auto_schedule_summary'),
            ],
        ];
    }
}
