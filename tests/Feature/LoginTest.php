<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_log_in(): void
    {
        $employee = Employee::factory()->create(['password' => 'password']);

        $this->post('/login', [
            'email' => $employee->email,
            'password' => 'password',
        ])->assertRedirect('/my-schedule');

        $this->assertAuthenticatedAs($employee);
    }
}
