<?php

namespace Tests\Feature;

use App\Models\AdHocDayOffRequest;
use App\Models\ConflictPair;
use App\Models\Employee;
use App\Models\RecurringDayOffRule;
use App\Models\Schedule;
use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ScheduleShiftTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_non_manager_cannot_assign_shift(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);

        $payload = ['date' => '2026-08-15', 'slot' => 'morning', 'employee_id' => $employee->id];

        $this->post('/schedules/2026-08/shifts', $payload)->assertRedirect('/login');
        $this->actingAs($employee)->post('/schedules/2026-08/shifts', $payload)->assertForbidden();
    }

    public function test_manager_can_assign_morning_and_evening_shifts_and_create_draft_schedule(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-15',
            'slot' => 'morning',
            'employee_id' => $employee->id,
        ])->assertRedirect();

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-16',
            'slot' => 'evening',
            'employee_id' => $employee->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('schedules', ['month' => '2026-08-01', 'status' => 'draft']);
        $schedule = Schedule::where('month', '2026-08-01')->firstOrFail();
        $this->assertDatabaseHas('shifts', ['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => '2026-08-16', 'slot' => 'evening']);
    }

    public function test_shift_assignment_validation_keeps_database_unchanged(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-09-01',
            'slot' => 'morning',
            'employee_id' => $employee->id,
        ])->assertSessionHasErrors('date');

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-15',
            'slot' => 'night',
            'employee_id' => $employee->id,
        ])->assertSessionHasErrors('slot');

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-15',
            'slot' => 'morning',
            'employee_id' => 999999,
        ])->assertSessionHasErrors('employee_id');

        $this->assertDatabaseCount('shifts', 0);
    }

    public function test_duplicate_employee_date_slot_is_rejected(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $payload = ['date' => '2026-08-15', 'slot' => 'morning', 'employee_id' => $employee->id];

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', $payload)->assertRedirect();
        $this->actingAs($manager)->post('/schedules/2026-08/shifts', $payload)->assertSessionHasErrors('slot');

        $this->assertDatabaseCount('shifts', 1);
    }

    public function test_manager_and_full_time_can_work_full_day_without_warning(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        foreach (['manager', 'full_time'] as $type) {
            $employee = Employee::factory()->create(['employee_type' => $type]);
            $date = $type === 'manager' ? '2026-08-15' : '2026-08-16';

            $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => $date, 'slot' => 'morning', 'employee_id' => $employee->id])->assertSessionMissing('warning');
            $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => $date, 'slot' => 'evening', 'employee_id' => $employee->id])->assertSessionMissing('warning');
        }

        $this->assertDatabaseCount('shifts', 4);
    }

    public function test_part_time_full_day_saves_with_warning(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create(['employee_type' => 'part_time']);

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-15', 'slot' => 'morning', 'employee_id' => $employee->id])->assertSessionMissing('warning');
        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-15', 'slot' => 'evening', 'employee_id' => $employee->id])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->actingAs($manager)->get('/schedules/2026-08')
            ->assertInertia(fn (Assert $page) => $page
                ->where('flash.warning.0', '兼職員工同日早班與晚班皆已指派。'));

        $this->assertDatabaseCount('shifts', 2);
    }

    public function test_guest_non_manager_and_manager_shift_removal(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        $shift = $this->shiftFor($employee, '2026-08-15', 'morning');

        $this->delete("/schedules/2026-08/shifts/{$shift->id}")->assertRedirect('/login');
        $this->actingAs($other)->delete("/schedules/2026-08/shifts/{$shift->id}")->assertForbidden();
        $this->actingAs($manager)->delete("/schedules/2026-08/shifts/{$shift->id}")->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['id' => $shift->id]);
    }

    public function test_guest_cannot_clear_month_shifts(): void
    {
        $shift = $this->shiftFor(Employee::factory()->create(), '2026-08-15', 'morning');

        $this->delete('/schedules/2026-08/shifts')->assertRedirect('/login');

        $this->assertDatabaseHas('shifts', ['id' => $shift->id]);
    }

    public function test_non_manager_cannot_clear_month_shifts(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);
        $shift = $this->shiftFor($employee, '2026-08-15', 'morning');

        $this->actingAs($employee)->delete('/schedules/2026-08/shifts')->assertForbidden();

        $this->assertDatabaseHas('shifts', ['id' => $shift->id]);
    }

    public function test_manager_can_clear_draft_month_shifts(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $schedule = $this->shiftFor($employee, '2026-08-15', 'morning')->schedule;
        $this->shiftFor($employee, '2026-08-16', 'evening');

        $this->actingAs($manager)->delete('/schedules/2026-08/shifts')->assertRedirect();

        $this->assertDatabaseHas('schedules', ['id' => $schedule->id, 'status' => 'draft']);
        $this->assertSame(0, Shift::where('schedule_id', $schedule->id)->count());
    }

    public function test_clear_month_shifts_does_not_affect_other_months(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $august = $this->shiftFor($employee, '2026-08-15', 'morning');
        $september = $this->shiftFor($employee, '2026-09-15', 'morning');

        $this->actingAs($manager)->delete('/schedules/2026-08/shifts')->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['id' => $august->id]);
        $this->assertDatabaseHas('shifts', ['id' => $september->id]);
    }

    public function test_published_month_shifts_cannot_be_cleared(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $first = $this->shiftFor($employee, '2026-08-15', 'morning', true);
        $second = $this->shiftFor($employee, '2026-08-16', 'evening', true);

        $this->actingAs($manager)->delete('/schedules/2026-08/shifts')
            ->assertSessionHasErrors(['schedule' => '已發布班表不可清除，請重新確認。']);

        $this->assertDatabaseHas('shifts', ['id' => $first->id]);
        $this->assertDatabaseHas('shifts', ['id' => $second->id]);
        $this->assertSame(2, Shift::where('schedule_id', $first->schedule_id)->count());
    }

    public function test_manager_can_clear_month_with_no_schedule_or_shifts(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->delete('/schedules/2026-08/shifts')->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('schedules', ['month' => '2026-08-01', 'status' => 'draft']);
        $this->assertDatabaseCount('shifts', 0);
    }

    public function test_schedule_admin_view_is_manager_only_and_shows_draft_data(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $shift = $this->shiftFor($employee, '2026-08-15', 'morning');

        $this->get('/schedules/2026-08')->assertRedirect('/login');
        $this->actingAs($employee)->get('/schedules/2026-08')->assertForbidden();
        $this->actingAs($manager)->get('/schedules/2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Schedule')
                ->where('schedule.status', 'draft')
                ->has('shifts', 1)
                ->where('shifts.0.id', $shift->id)
                ->where('employees.0.id', $manager->id)
                ->where('employees.1.id', $employee->id)
                ->where('employees.1.name', $employee->name)
                ->where('employees.1.employee_type', $employee->employee_type));
    }

    public function test_my_schedule_hides_draft_and_shows_all_published_shifts(): void
    {
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create(['name' => 'Other Employee']);
        $own = $this->shiftFor($employee, '2026-08-15', 'morning');
        $otherShift = $this->shiftFor($other, '2026-08-16', 'evening');

        $this->actingAs($employee)->get('/my-schedule?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MySchedule')->where('message', '尚無已發布班表')->where('shifts', []));

        $own->schedule->update(['status' => 'published', 'published_at' => now()]);

        $this->actingAs($employee)->get('/my-schedule?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', null)
                ->has('shifts', 2)
                ->where('shifts.0.id', $own->id)
                ->where('shifts.0.employee_id', $employee->id)
                ->where('shifts.0.employee_name', $employee->name)
                ->where('shifts.1.id', $otherShift->id)
                ->where('shifts.1.employee_id', $other->id)
                ->where('shifts.1.employee_name', 'Other Employee'));
    }

    public function test_manager_my_schedule_hides_draft_shifts(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $this->shiftFor($manager, '2026-08-15', 'morning');
        $this->shiftFor($employee, '2026-08-15', 'evening');

        $this->actingAs($manager)->get('/my-schedule?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', '尚無已發布班表')
                ->where('shifts', []));
    }

    public function test_manager_my_schedule_shows_empty_message_when_month_has_no_published_shifts(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);

        $this->actingAs($manager)->get('/my-schedule?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', '尚無已發布班表')
                ->where('shifts', []));
    }

    public function test_manager_my_schedule_shows_all_employees_shifts(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $other = Employee::factory()->create(['name' => 'Other Employee']);
        $own = $this->shiftFor($manager, '2026-08-15', 'morning');
        $otherShift = $this->shiftFor($other, '2026-08-16', 'evening');
        $own->schedule->update(['status' => 'published', 'published_at' => now()]);

        $this->actingAs($manager)->get('/my-schedule?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MySchedule')
                ->where('message', null)
                ->has('shifts', 2)
                ->where('shifts.0.id', $own->id)
                ->where('shifts.0.employee_id', $manager->id)
                ->where('shifts.0.employee_name', $manager->name)
                ->where('shifts.1.id', $otherShift->id)
                ->where('shifts.1.employee_id', $other->id)
                ->where('shifts.1.employee_name', 'Other Employee'));
    }

    public function test_publish_requires_manager_and_is_idempotent(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);

        $this->post('/schedules/2026-08/publish')->assertRedirect('/login');
        $this->actingAs($employee)->post('/schedules/2026-08/publish')->assertForbidden();
        $this->actingAs($manager)->post('/schedules/2026-08/publish')->assertRedirect();

        $schedule->refresh();
        $publishedAt = $schedule->published_at;
        $this->assertSame('published', $schedule->status);
        $this->assertNotNull($publishedAt);

        $this->actingAs($manager)->post('/schedules/2026-08/publish')->assertRedirect();

        $this->assertTrue($schedule->refresh()->published_at->equalTo($publishedAt));
    }

    public function test_published_schedule_stays_editable_and_my_schedule_reflects_live_state(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-15', 'slot' => 'morning', 'employee_id' => $employee->id])->assertRedirect();

        $shift = Shift::firstOrFail();
        $this->actingAs($employee)->get('/my-schedule?month=2026-08')->assertInertia(fn (Assert $page) => $page->has('shifts', 1));

        $this->actingAs($manager)->delete("/schedules/2026-08/shifts/{$shift->id}")->assertRedirect();
        $this->actingAs($employee)->get('/my-schedule?month=2026-08')->assertInertia(fn (Assert $page) => $page->where('shifts', []));
    }

    public function test_manager_my_schedule_reflects_live_team_state_after_shift_add_and_remove(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $other = Employee::factory()->create();
        Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-15', 'slot' => 'morning', 'employee_id' => $employee->id])->assertRedirect();
        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-16', 'slot' => 'morning', 'employee_id' => $other->id])->assertRedirect();

        $employeeShift = Shift::where('employee_id', $employee->id)->firstOrFail();
        $this->actingAs($manager)->get('/my-schedule?month=2026-08')->assertInertia(fn (Assert $page) => $page->has('shifts', 2));
        $this->actingAs($employee)->get('/my-schedule?month=2026-08')->assertInertia(fn (Assert $page) => $page->has('shifts', 2));

        $this->actingAs($manager)->delete("/schedules/2026-08/shifts/{$employeeShift->id}")->assertRedirect();

        $this->actingAs($manager)->get('/my-schedule?month=2026-08')->assertInertia(fn (Assert $page) => $page
            ->has('shifts', 1)
            ->where('shifts.0.employee_id', $other->id));
        $this->actingAs($employee)->get('/my-schedule?month=2026-08')->assertInertia(fn (Assert $page) => $page
            ->has('shifts', 1)
            ->where('shifts.0.employee_id', $other->id));
    }

    public function test_empty_schedule_can_be_published(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);

        $this->actingAs($manager)->post('/schedules/2026-08/publish')->assertRedirect();

        $this->assertDatabaseHas('schedules', ['month' => '2026-08-01', 'status' => 'published']);
        $this->assertDatabaseCount('shifts', 0);
    }

    public function test_day_off_hits_warn_but_do_not_block_manual_shift_assignment(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();

        RecurringDayOffRule::create(['employee_id' => $employee->id, 'mode' => 'weekly', 'weekday' => 6]);
        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-15', 'slot' => 'morning', 'employee_id' => $employee->id])
            ->assertRedirect()
            ->assertSessionHas('warning');

        AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-08-16', 'status' => 'approved']);
        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-16', 'slot' => 'morning', 'employee_id' => $employee->id])
            ->assertRedirect()
            ->assertSessionHas('warning');

        RecurringDayOffRule::create(['employee_id' => $employee->id, 'mode' => 'monthly', 'day_of_month' => 31]);
        $this->actingAs($manager)->post('/schedules/2026-02/shifts', ['date' => '2026-02-28', 'slot' => 'morning', 'employee_id' => $employee->id])
            ->assertRedirect()
            ->assertSessionHas('warning');

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', ['date' => '2026-08-17', 'slot' => 'morning', 'employee_id' => $employee->id])
            ->assertRedirect()
            ->assertSessionMissing('warning');

        $this->assertDatabaseCount('shifts', 4);
    }

    public function test_approving_ad_hoc_day_off_deletes_employee_shifts_for_that_date(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create();
        $shift = $this->shiftFor($employee, today()->toDateString(), 'morning', true);
        $request = AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => today()->toDateString(), 'status' => 'pending']);

        $this->actingAs($employee)->get('/my-schedule')->assertInertia(fn (Assert $page) => $page->has('shifts', 1));
        $this->actingAs($manager)->post("/day-offs/ad-hoc/{$request->id}/approve")->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['id' => $shift->id]);
        $this->actingAs($employee)->get('/my-schedule')->assertInertia(fn (Assert $page) => $page->where('shifts', []));
    }

    public function test_manual_shift_assignment_warns_on_scheduling_conflict_without_blocking_save(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();
        ConflictPair::create(['employee_a_id' => min($a->id, $b->id), 'employee_b_id' => max($a->id, $b->id)]);
        $this->shiftFor($a, '2026-08-15', 'morning');

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-15',
            'slot' => 'morning',
            'employee_id' => $b->id,
        ])->assertRedirect()->assertSessionHas('warning');

        $this->assertDatabaseHas('shifts', ['employee_id' => $b->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_scheduling_conflict_does_not_warn_for_different_slot(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();
        ConflictPair::create(['employee_a_id' => min($a->id, $b->id), 'employee_b_id' => max($a->id, $b->id)]);
        $this->shiftFor($a, '2026-08-15', 'morning');

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-15',
            'slot' => 'evening',
            'employee_id' => $b->id,
        ])->assertRedirect()->assertSessionMissing('warning');

        $this->assertDatabaseHas('shifts', ['employee_id' => $b->id, 'date' => '2026-08-15', 'slot' => 'evening']);
    }

    public function test_manual_shift_assignment_without_conflict_pair_has_no_conflict_warning(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();
        $this->shiftFor($a, '2026-08-15', 'morning');

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-15',
            'slot' => 'morning',
            'employee_id' => $b->id,
        ])->assertRedirect()->assertSessionMissing('warning');

        $this->assertDatabaseHas('shifts', ['employee_id' => $b->id, 'date' => '2026-08-15', 'slot' => 'morning']);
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
