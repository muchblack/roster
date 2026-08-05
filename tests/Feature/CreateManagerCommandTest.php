<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateManagerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_a_manager_account_with_default_credentials(): void
    {
        $this->artisan('employees:create-manager')->assertSuccessful();

        $employee = Employee::where('email', 'manager@example.com')->firstOrFail();

        $this->assertSame('Default Manager', $employee->name);
        $this->assertSame('manager', $employee->employee_type);
    }

    public function test_updates_an_existing_employee_into_a_manager_when_email_already_exists(): void
    {
        $employee = Employee::factory()->create([
            'email' => 'boss@example.com',
            'employee_type' => 'part_time',
        ]);

        $this->artisan('employees:create-manager', [
            '--name' => 'Boss',
            '--email' => 'boss@example.com',
            '--password' => 'secret1234',
        ])->assertSuccessful();

        $this->assertSame('manager', $employee->refresh()->employee_type);
    }

    public function test_rejects_an_invalid_email(): void
    {
        $this->artisan('employees:create-manager', ['--email' => 'not-an-email'])
            ->assertFailed();

        $this->assertFalse(Employee::where('email', 'not-an-email')->exists());
    }
}
