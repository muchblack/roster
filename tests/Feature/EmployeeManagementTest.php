<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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
}
