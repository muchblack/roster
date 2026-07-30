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

    public function test_non_manager_cannot_approve_ad_hoc_day_off_request(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => $employee->id,
            'date' => today()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($employee)->post("/day-offs/ad-hoc/{$request->id}/approve")->assertForbidden();

        $this->assertDatabaseHas('ad_hoc_day_off_requests', [
            'id' => $request->id,
            'status' => 'pending',
            'reviewed_by_employee_id' => null,
            'reviewed_at' => null,
        ]);
    }

    public function test_manager_can_approve_pending_ad_hoc_day_off_request(): void
    {
        $employee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => $employee->id,
            'date' => today()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/day-offs/ad-hoc/{$request->id}/approve")->assertRedirect();

        $request->refresh();
        $this->assertSame('approved', $request->status);
        $this->assertSame($manager->id, $request->reviewed_by_employee_id);
        $this->assertNotNull($request->reviewed_at);
    }

    public function test_approved_ad_hoc_day_off_keeps_current_schedule_view_without_shift_model(): void
    {
        $employee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => $employee->id,
            'date' => today()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/day-offs/ad-hoc/{$request->id}/approve")->assertRedirect();

        $this->actingAs($employee)
            ->get('/my-schedule')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', '尚無已發布班表'));
    }

    public function test_reviewed_ad_hoc_day_off_request_cannot_be_approved_again(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => Employee::factory()->create()->id,
            'date' => today()->toDateString(),
            'status' => 'approved',
        ]);

        $this->actingAs($manager)->post("/day-offs/ad-hoc/{$request->id}/approve")->assertStatus(422);

        $this->assertDatabaseHas('ad_hoc_day_off_requests', [
            'id' => $request->id,
            'status' => 'approved',
            'reviewed_by_employee_id' => null,
        ]);
    }

    public function test_non_manager_cannot_reject_ad_hoc_day_off_request(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'part_time']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => $employee->id,
            'date' => today()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($employee)->post("/day-offs/ad-hoc/{$request->id}/reject")->assertForbidden();

        $this->assertDatabaseHas('ad_hoc_day_off_requests', [
            'id' => $request->id,
            'status' => 'pending',
            'reviewed_by_employee_id' => null,
            'reviewed_at' => null,
        ]);
    }

    public function test_manager_can_reject_pending_ad_hoc_day_off_request(): void
    {
        $employee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => $employee->id,
            'date' => today()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/day-offs/ad-hoc/{$request->id}/reject")->assertRedirect();

        $request->refresh();
        $this->assertSame('rejected', $request->status);
        $this->assertSame($manager->id, $request->reviewed_by_employee_id);
        $this->assertNotNull($request->reviewed_at);
    }

    public function test_rejected_ad_hoc_day_off_keeps_current_schedule_view(): void
    {
        $employee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => $employee->id,
            'date' => today()->toDateString(),
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/day-offs/ad-hoc/{$request->id}/reject")->assertRedirect();

        $this->actingAs($employee)
            ->get('/my-schedule')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', '尚無已發布班表'));
    }

    public function test_reviewed_ad_hoc_day_off_request_cannot_be_rejected_again(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $request = AdHocDayOffRequest::create([
            'employee_id' => Employee::factory()->create()->id,
            'date' => today()->toDateString(),
            'status' => 'rejected',
        ]);

        $this->actingAs($manager)->post("/day-offs/ad-hoc/{$request->id}/reject")->assertStatus(422);

        $this->assertDatabaseHas('ad_hoc_day_off_requests', [
            'id' => $request->id,
            'status' => 'rejected',
            'reviewed_by_employee_id' => null,
        ]);
    }
}
