<?php

namespace Tests\Feature;

use App\Models\AdHocDayOffRequest;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdHocDayOffRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_create_ad_hoc_day_off_request(): void
    {
        $this->post('/day-offs/ad-hoc', [
            'date' => today()->toDateString(),
        ])->assertRedirect('/login');
    }

    public function test_employee_can_create_pending_ad_hoc_day_off_request(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/ad-hoc', [
            'date' => today()->toDateString(),
        ])->assertRedirect();

        $this->assertDatabaseHas('ad_hoc_day_off_requests', [
            'employee_id' => $employee->id,
            'date' => today()->toDateString(),
            'status' => 'pending',
            'reviewed_by_employee_id' => null,
            'reviewed_at' => null,
        ]);
    }

    public function test_ad_hoc_day_off_request_requires_valid_today_or_future_date(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/ad-hoc', [
            'date' => 'not-a-date',
        ])->assertSessionHasErrors('date');

        $this->actingAs($employee)->post('/day-offs/ad-hoc', [
            'date' => today()->subDay()->toDateString(),
        ])->assertSessionHasErrors('date');

        $this->assertDatabaseCount('ad_hoc_day_off_requests', 0);
    }

    public function test_pending_ad_hoc_day_off_request_does_not_change_current_schedule_view(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/ad-hoc', [
            'date' => today()->toDateString(),
        ])->assertRedirect();

        $this->actingAs($employee)
            ->get('/my-schedule')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', '尚無已發布班表'));
    }

    public function test_pending_or_approved_ad_hoc_day_off_request_blocks_duplicate_for_same_employee_date(): void
    {
        $employee = Employee::factory()->create();
        $date = today()->toDateString();

        AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'pending']);
        $this->actingAs($employee)->post('/day-offs/ad-hoc', ['date' => $date])->assertSessionHasErrors('date');

        AdHocDayOffRequest::query()->delete();
        AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'approved']);
        $this->actingAs($employee)->post('/day-offs/ad-hoc', ['date' => $date])->assertSessionHasErrors('date');

        $this->assertDatabaseCount('ad_hoc_day_off_requests', 1);
    }

    public function test_rejected_ad_hoc_day_off_request_does_not_block_duplicate_date(): void
    {
        $employee = Employee::factory()->create();
        $date = today()->toDateString();

        AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => $date, 'status' => 'rejected']);

        $this->actingAs($employee)->post('/day-offs/ad-hoc', ['date' => $date])->assertRedirect();

        $this->assertDatabaseCount('ad_hoc_day_off_requests', 2);
        $this->assertDatabaseHas('ad_hoc_day_off_requests', [
            'employee_id' => $employee->id,
            'date' => $date,
            'status' => 'pending',
        ]);
    }
}
