<?php

namespace Tests\Feature;

use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MyScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_schedule_requires_authentication(): void
    {
        $this->get('/my-schedule')->assertRedirect('/login');
    }

    public function test_authenticated_employee_can_view_empty_schedule(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'part_time']);

        $this->actingAs($employee)
            ->get('/my-schedule')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', '尚無已發布班表'));
    }
}
