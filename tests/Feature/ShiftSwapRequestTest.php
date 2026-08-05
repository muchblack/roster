<?php

namespace Tests\Feature;

use App\Models\ConflictPair;
use App\Models\Employee;
use App\Models\RecurringDayOffRule;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftSwapRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ShiftSwapRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_create_shift_swap_request(): void
    {
        $this->post('/shift-swaps', [
            'mode' => 'swap',
            'source_shift_id' => 1,
            'target_shift_id' => 2,
        ])->assertRedirect('/login');
    }

    public function test_employee_can_create_pending_swap_request_without_changing_shifts(): void
    {
        $employee = Employee::factory()->create();
        $colleague = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $target = $this->shiftFor($colleague, '2026-08-15', 'evening', true);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'swap',
            'source_shift_id' => $source->id,
            'target_shift_id' => $target->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('shift_swap_requests', [
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'swap',
            'target_shift_id' => $target->id,
            'target_date' => null,
            'target_slot' => null,
            'status' => 'pending',
            'reviewed_by_employee_id' => null,
            'reviewed_at' => null,
        ]);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['id' => $target->id, 'employee_id' => $colleague->id, 'date' => '2026-08-15', 'slot' => 'evening']);
    }

    public function test_employee_can_create_pending_reassign_request_without_changing_shift(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'reassign',
            'source_shift_id' => $source->id,
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
        ])->assertRedirect();

        $this->assertDatabaseHas('shift_swap_requests', [
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_shift_id' => null,
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_employee_cannot_create_shift_swap_request_for_another_employees_shift(): void
    {
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        $source = $this->shiftFor($other, '2026-08-15', 'morning', true);
        $target = $this->shiftFor($employee, '2026-08-15', 'evening', true);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'swap',
            'source_shift_id' => $source->id,
            'target_shift_id' => $target->id,
        ])->assertForbidden();

        $this->assertDatabaseCount('shift_swap_requests', 0);
    }

    public function test_shift_swap_request_validation_keeps_database_unchanged(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $target = $this->shiftFor(Employee::factory()->create(), '2026-08-15', 'evening', true);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'other',
            'source_shift_id' => $source->id,
        ])->assertSessionHasErrors('mode');

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'swap',
            'source_shift_id' => $source->id,
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
        ])->assertSessionHasErrors(['target_shift_id', 'target_date', 'target_slot']);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'swap',
            'source_shift_id' => $source->id,
            'target_shift_id' => $source->id,
        ])->assertSessionHasErrors('target_shift_id');

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'reassign',
            'source_shift_id' => $source->id,
            'target_shift_id' => $target->id,
            'target_date' => '2026-08-20',
            'target_slot' => 'night',
        ])->assertSessionHasErrors(['target_shift_id', 'target_slot']);

        $this->assertDatabaseCount('shift_swap_requests', 0);
    }

    public function test_shift_swap_request_requires_source_shift_in_published_schedule(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning');
        $target = $this->shiftFor(Employee::factory()->create(), '2026-08-15', 'evening', true);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'swap',
            'source_shift_id' => $source->id,
            'target_shift_id' => $target->id,
        ])->assertSessionHasErrors('source_shift_id');

        $this->assertDatabaseCount('shift_swap_requests', 0);
    }

    public function test_reassign_request_target_date_must_stay_in_source_month(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'reassign',
            'source_shift_id' => $source->id,
            'target_date' => '2026-09-01',
            'target_slot' => 'evening',
        ])->assertSessionHasErrors('target_date');

        $this->assertDatabaseCount('shift_swap_requests', 0);
    }

    public function test_source_shift_can_have_only_one_pending_swap_request(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $target = $this->shiftFor(Employee::factory()->create(), '2026-08-15', 'evening', true);
        ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'swap',
            'target_shift_id' => $target->id,
            'status' => 'pending',
        ]);

        $this->actingAs($employee)->post('/shift-swaps', [
            'mode' => 'reassign',
            'source_shift_id' => $source->id,
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
        ])->assertSessionHasErrors('source_shift_id');

        $this->assertDatabaseCount('shift_swap_requests', 1);
    }

    public function test_guest_cannot_approve_shift_swap_request(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->post("/shift-swaps/{$request->id}/approve")->assertRedirect('/login');
        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'pending']);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_non_manager_cannot_approve_shift_swap_request(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($employee)->post("/shift-swaps/{$request->id}/approve")->assertForbidden();
        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'pending', 'reviewed_by_employee_id' => null]);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_manager_can_approve_swap_request_and_exchange_shift_employees(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $colleague = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $target = $this->shiftFor($colleague, '2026-08-15', 'evening', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'swap',
            'target_shift_id' => $target->id,
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")->assertRedirect();

        $this->assertDatabaseHas('shift_swap_requests', [
            'id' => $request->id,
            'status' => 'approved',
            'reviewed_by_employee_id' => $manager->id,
        ]);
        $this->assertNotNull($request->refresh()->reviewed_at);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'employee_id' => $colleague->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['id' => $target->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'evening']);
    }

    public function test_manager_can_approve_reassign_request_and_update_source_shift(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")->assertRedirect();

        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'approved', 'reviewed_by_employee_id' => $manager->id]);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'employee_id' => $employee->id, 'date' => '2026-08-20', 'slot' => 'evening']);
    }

    public function test_my_schedule_reflects_shift_swap_only_after_approval(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($employee)->get('/my-schedule?month=2026-08')
            ->assertInertia(fn (Assert $page) => $page->where('shifts.0.date', '2026-08-15')->where('shifts.0.slot', 'morning'));

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")->assertRedirect();

        $this->actingAs($employee)->get('/my-schedule?month=2026-08')
            ->assertInertia(fn (Assert $page) => $page->where('shifts.0.date', '2026-08-20')->where('shifts.0.slot', 'evening'));
    }

    public function test_reviewed_shift_swap_request_cannot_be_approved_again(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'approved',
            'reviewed_by_employee_id' => $manager->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")->assertStatus(422);

        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'approved']);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_shift_swap_approval_rejects_unique_shift_conflict_without_changes(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $this->shiftFor($employee, '2026-08-20', 'evening', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")->assertStatus(422);

        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'pending']);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_guest_cannot_reject_shift_swap_request(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->post("/shift-swaps/{$request->id}/reject")->assertRedirect('/login');
        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'pending']);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_non_manager_cannot_reject_shift_swap_request(): void
    {
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($employee)->post("/shift-swaps/{$request->id}/reject")->assertForbidden();
        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'pending', 'reviewed_by_employee_id' => null]);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_manager_can_reject_pending_shift_swap_without_changing_shifts(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/reject")->assertRedirect();

        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'rejected', 'reviewed_by_employee_id' => $manager->id]);
        $this->assertNotNull($request->refresh()->reviewed_at);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_reviewed_shift_swap_request_cannot_be_rejected_again(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'rejected',
            'reviewed_by_employee_id' => $manager->id,
            'reviewed_at' => now(),
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/reject")->assertStatus(422);

        $this->assertDatabaseHas('shift_swap_requests', ['id' => $request->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_approving_swap_warns_on_scheduling_conflict_without_blocking_change(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $colleague = Employee::factory()->create();
        $conflicting = Employee::factory()->create();
        ConflictPair::create(['employee_a_id' => min($employee->id, $conflicting->id), 'employee_b_id' => max($employee->id, $conflicting->id)]);
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $target = $this->shiftFor($colleague, '2026-08-15', 'evening', true);
        $this->shiftFor($conflicting, '2026-08-15', 'evening', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'swap',
            'target_shift_id' => $target->id,
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('shifts', ['id' => $target->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'evening']);
    }

    public function test_approving_reassign_warns_on_scheduling_conflict_without_blocking_change(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $conflicting = Employee::factory()->create();
        ConflictPair::create(['employee_a_id' => min($employee->id, $conflicting->id), 'employee_b_id' => max($employee->id, $conflicting->id)]);
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $this->shiftFor($conflicting, '2026-08-20', 'evening', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'employee_id' => $employee->id, 'date' => '2026-08-20', 'slot' => 'evening']);
    }

    public function test_approving_shift_swap_reuses_day_off_and_full_day_warnings(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create(['employee_type' => 'part_time']);
        RecurringDayOffRule::create(['employee_id' => $employee->id, 'mode' => 'monthly', 'day_of_month' => 20]);
        $source = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $this->shiftFor($employee, '2026-08-20', 'morning', true);
        $request = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post("/shift-swaps/{$request->id}/approve")
            ->assertRedirect()
            ->assertSessionHas('warning', fn (array $warnings) => in_array('員工該日有固定請假。', $warnings, true)
                && in_array('兼職員工同日早班與晚班皆已指派。', $warnings, true));

        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'employee_id' => $employee->id, 'date' => '2026-08-20', 'slot' => 'evening']);
    }

    private function shiftFor(Employee $employee, string $date, string $slot, bool $published = false): Shift
    {
        $schedule = Schedule::firstOrCreate(
            ['month' => substr($date, 0, 7).'-01'],
            ['status' => $published ? 'published' : 'draft', 'published_at' => $published ? now() : null],
        );

        return Shift::create([
            'schedule_id' => $schedule->id,
            'employee_id' => $employee->id,
            'date' => $date,
            'slot' => $slot,
        ]);
    }
}
