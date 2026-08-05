<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_create_employee(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $response = $this->actingAs($manager)->post('/employees', [
            'name' => 'Part Timer',
            'email' => 'part@example.com',
            'password' => 'password',
            'employee_type' => 'part_time',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('employees', [
            'name' => 'Part Timer',
            'email' => 'part@example.com',
            'employee_type' => 'part_time',
        ]);
        $this->assertTrue(Hash::check('password', Employee::where('email', 'part@example.com')->value('password')));
    }

    public function test_non_manager_cannot_create_employee(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);

        $this->actingAs($employee)->post('/employees', [
            'name' => 'New Employee',
            'email' => 'new@example.com',
            'password' => 'password',
            'employee_type' => 'part_time',
        ])->assertForbidden();

        $this->assertDatabaseMissing('employees', ['email' => 'new@example.com']);
    }

    public function test_guest_cannot_create_employee(): void
    {
        $this->post('/employees', [
            'name' => 'New Employee',
            'email' => 'new@example.com',
            'password' => 'password',
            'employee_type' => 'part_time',
        ])->assertRedirect('/login');

        $this->assertDatabaseMissing('employees', ['email' => 'new@example.com']);
    }

    public function test_duplicate_email_shows_traditional_chinese_error(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        Employee::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($manager)->post('/employees', [
            'name' => 'New Employee',
            'email' => 'taken@example.com',
            'password' => 'password',
            'employee_type' => 'part_time',
        ])->assertSessionHasErrors(['email' => '此 Email 已被使用。']);
    }

    public function test_guest_cannot_view_employees(): void
    {
        $this->get('/employees')->assertRedirect('/login');
    }

    public function test_non_manager_cannot_view_employees(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);

        $this->actingAs($employee)->get('/employees')->assertForbidden();
    }

    public function test_manager_can_view_employees_without_passwords(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create([
            'name' => 'Part Timer',
            'email' => 'part@example.com',
            'employee_type' => 'part_time',
        ]);

        $response = $this->actingAs($manager)->get('/employees');

        $response
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Employees')
                ->has('employees', 2)
                ->where('employees.0.id', $manager->id)
                ->where('employees.0.name', $manager->name)
                ->where('employees.0.email', $manager->email)
                ->where('employees.0.employee_type', 'manager')
                ->where('employees.1.id', $employee->id)
                ->where('employees.1.name', 'Part Timer')
                ->where('employees.1.email', 'part@example.com')
                ->where('employees.1.employee_type', 'part_time'));

        $props = $response->viewData('page')['props'];
        $this->assertArrayNotHasKey('password', $props['employees'][0]);
        $this->assertArrayNotHasKey('password', $props['employees'][1]);
    }
}
