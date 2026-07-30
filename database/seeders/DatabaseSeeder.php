<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Local bootstrap manager: manager@example.com / password
        Employee::query()->updateOrCreate(
            ['email' => 'manager@example.com'],
            [
                'name' => 'Default Manager',
                'password' => 'password',
                'employee_type' => 'manager',
            ],
        );
    }
}
