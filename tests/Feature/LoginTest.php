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

    public function test_login_fails_with_wrong_password(): void
    {
        $employee = Employee::factory()->create(['password' => 'password']);

        $this->post('/login', [
            'email' => $employee->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_fails_with_unknown_email(): void
    {
        $this->post('/login', [
            'email' => 'missing@example.com',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->post('/login', [
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->post('/login', [
            'email' => 'employee@example.com',
        ])->assertSessionHasErrors('password');

        $this->assertGuest();
    }

    public function test_relogging_in_replaces_previous_session(): void
    {
        $first = Employee::factory()->create(['password' => 'password']);
        $second = Employee::factory()->create(['password' => 'password']);

        $this->actingAs($first)->post('/login', [
            'email' => $second->email,
            'password' => 'password',
        ])->assertRedirect('/my-schedule');

        $this->assertAuthenticatedAs($second);
    }

    public function test_guest_cannot_logout(): void
    {
        $this->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_employee_can_logout(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_logout_invalidates_session_for_protected_routes(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/logout')->assertRedirect('/login');

        $this->get('/my-schedule')->assertRedirect('/login');
    }
}
