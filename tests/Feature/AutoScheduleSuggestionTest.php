<?php

namespace Tests\Feature;

use App\Models\AdHocDayOffRequest;
use App\Models\ConflictPair;
use App\Models\Employee;
use App\Models\RecurringDayOffRule;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftSwapRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AutoScheduleSuggestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_trigger_auto_schedule_suggestion(): void
    {
        $this->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect('/login');

        $this->assertDatabaseCount('schedules', 0);
    }

    public function test_non_manager_cannot_trigger_auto_schedule_suggestion(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);

        $this->actingAs($employee)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertForbidden();

        $this->assertDatabaseCount('schedules', 0);
    }

    public function test_auto_schedule_requires_valid_month(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/not-a-month/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertSessionHasErrors('month');

        $this->assertDatabaseCount('schedules', 0);
    }

    public function test_auto_schedule_validates_weights_and_minimum_headcount(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 0,
            'minimum_headcount_weight' => 101,
            'fair_distribution_weight' => -1,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertSessionHasErrors(['minimum_headcount', 'minimum_headcount_weight', 'fair_distribution_weight']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 0,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertSessionHasErrors('weights');

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 0,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 1,
            'minimum_shifts_weight' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseCount('schedules', 1);
    }

    public function test_auto_schedule_validates_minimum_monthly_shifts(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_shifts_weight' => 0,
        ])->assertSessionHasErrors('minimum_monthly_shifts');

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 63,
            'minimum_shifts_weight' => 0,
        ])->assertSessionHasErrors(['minimum_monthly_shifts' => '最低工作班次必須介於 0 到 62。']);

        $this->assertDatabaseCount('schedules', 0);
    }

    public function test_auto_schedule_validates_minimum_shifts_weight(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
        ])->assertSessionHasErrors('minimum_shifts_weight');

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 101,
        ])->assertSessionHasErrors(['minimum_shifts_weight' => '最低工作班次權重必須介於 0 到 100。']);

        $this->assertDatabaseCount('schedules', 0);
    }

    public function test_auto_schedule_creates_draft_schedule_for_valid_request(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('schedules', ['month' => '2026-08-01', 'status' => 'draft']);
    }

    public function test_auto_schedule_creates_morning_and_evening_shifts_for_entire_month(): void
    {
        $employee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $schedule = Schedule::where('month', '2026-08-01')->firstOrFail();
        $this->assertDatabaseCount('shifts', 62);
        $this->assertDatabaseHas('shifts', ['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        $this->assertSame(1, Shift::where('schedule_id', $schedule->id)->whereDate('date', '2026-08-31')->where('slot', 'evening')->count());
    }

    public function test_auto_schedule_shift_dates_stay_in_target_month(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-02/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertSame(56, Shift::whereBetween('date', ['2026-02-01', '2026-02-28'])->count());
        $this->assertSame(0, Shift::where('date', '<', '2026-02-01')->orWhere('date', '>', '2026-02-28')->count());
    }

    public function test_auto_schedule_does_not_duplicate_employee_date_slot(): void
    {
        Employee::factory()->count(2)->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $duplicates = Shift::selectRaw('employee_id, date, slot, count(*) as total')
            ->groupBy('employee_id', 'date', 'slot')
            ->having('total', '>', 1)
            ->count();

        $this->assertSame(0, $duplicates);
    }

    public function test_auto_schedule_avoids_weekly_recurring_day_off_when_another_candidate_exists(): void
    {
        $dayOffEmployee = Employee::factory()->create();
        $available = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        RecurringDayOffRule::create(['employee_id' => $dayOffEmployee->id, 'mode' => 'weekly', 'weekday' => 6]);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['employee_id' => $dayOffEmployee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $available->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_auto_schedule_avoids_monthly_recurring_day_off_when_another_candidate_exists(): void
    {
        $dayOffEmployee = Employee::factory()->create();
        $available = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        RecurringDayOffRule::create(['employee_id' => $dayOffEmployee->id, 'mode' => 'monthly', 'day_of_month' => 15]);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['employee_id' => $dayOffEmployee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $available->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_auto_schedule_avoids_monthly_recurring_day_off_rolled_to_short_month_end(): void
    {
        $dayOffEmployee = Employee::factory()->create();
        $available = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        RecurringDayOffRule::create(['employee_id' => $dayOffEmployee->id, 'mode' => 'monthly', 'day_of_month' => 31]);

        $this->actingAs($manager)->post('/schedules/2026-02/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['employee_id' => $dayOffEmployee->id, 'date' => '2026-02-28', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $available->id, 'date' => '2026-02-28', 'slot' => 'morning']);
    }

    public function test_auto_schedule_avoids_approved_ad_hoc_day_off_when_another_candidate_exists(): void
    {
        $dayOffEmployee = Employee::factory()->create();
        $available = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        AdHocDayOffRequest::create(['employee_id' => $dayOffEmployee->id, 'date' => '2026-08-15', 'status' => 'approved']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['employee_id' => $dayOffEmployee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $available->id, 'date' => '2026-08-15', 'slot' => 'morning']);
    }

    public function test_auto_schedule_ignores_pending_and_rejected_ad_hoc_day_off_requests(): void
    {
        $candidate = Employee::factory()->create();
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        AdHocDayOffRequest::create(['employee_id' => $candidate->id, 'date' => '2026-08-15', 'status' => 'pending']);
        AdHocDayOffRequest::create(['employee_id' => $candidate->id, 'date' => '2026-08-16', 'status' => 'rejected']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['employee_id' => $candidate->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $candidate->id, 'date' => '2026-08-16', 'slot' => 'morning']);
    }

    public function test_auto_schedule_uses_live_shifts_and_ignores_unreviewed_shift_swap_requests(): void
    {
        $employee = Employee::factory()->create();
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);
        $source = Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['id' => $source->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        $this->assertSame(1, Shift::whereDate('date', '2026-08-15')->where('slot', 'morning')->count());
    }

    public function test_auto_schedule_avoids_scheduling_conflict_when_another_candidate_exists(): void
    {
        $conflicted = Employee::factory()->create();
        $existing = Employee::factory()->create();
        $available = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $existing->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        ConflictPair::create(['employee_a_id' => min($conflicted->id, $existing->id), 'employee_b_id' => max($conflicted->id, $existing->id)]);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['employee_id' => $conflicted->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $available->id, 'date' => '2026-08-01', 'slot' => 'morning']);
    }

    public function test_auto_schedule_conflict_pair_does_not_apply_to_different_slot(): void
    {
        $candidate = Employee::factory()->create();
        $existing = Employee::factory()->create();
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $existing->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        ConflictPair::create(['employee_a_id' => min($candidate->id, $existing->id), 'employee_b_id' => max($candidate->id, $existing->id)]);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['employee_id' => $candidate->id, 'date' => '2026-08-01', 'slot' => 'evening']);
    }

    public function test_auto_schedule_avoids_part_time_full_day_when_another_candidate_exists(): void
    {
        $partTime = Employee::factory()->create(['employee_type' => 'part_time']);
        $available = Employee::factory()->create(['employee_type' => 'full_time']);
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $partTime->id, 'date' => '2026-08-01', 'slot' => 'morning']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseMissing('shifts', ['employee_id' => $partTime->id, 'date' => '2026-08-01', 'slot' => 'evening']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $available->id, 'date' => '2026-08-01', 'slot' => 'evening']);
    }

    public function test_auto_schedule_minimum_headcount_weight_changes_whether_penalized_candidate_is_used(): void
    {
        $lowWeightPartTime = Employee::factory()->create(['employee_type' => 'part_time']);
        $lowWeightBusy = Employee::factory()->create(['employee_type' => 'full_time']);
        $highWeightPartTime = Employee::factory()->create(['employee_type' => 'part_time']);
        $highWeightBusy = Employee::factory()->create(['employee_type' => 'full_time']);
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $lowSchedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);
        Shift::create(['schedule_id' => $lowSchedule->id, 'employee_id' => $lowWeightPartTime->id, 'date' => '2026-08-31', 'slot' => 'morning']);
        for ($day = 1; $day <= 20; $day++) {
            Shift::create(['schedule_id' => $lowSchedule->id, 'employee_id' => $lowWeightBusy->id, 'date' => sprintf('2026-08-%02d', $day), 'slot' => 'morning']);
        }
        foreach ([$highWeightPartTime, $highWeightBusy, $manager] as $employee) {
            AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-08-31', 'status' => 'approved']);
        }

        $highSchedule = Schedule::create(['month' => '2026-09-01', 'status' => 'draft']);
        Shift::create(['schedule_id' => $highSchedule->id, 'employee_id' => $highWeightPartTime->id, 'date' => '2026-09-30', 'slot' => 'morning']);
        for ($day = 1; $day <= 20; $day++) {
            Shift::create(['schedule_id' => $highSchedule->id, 'employee_id' => $highWeightBusy->id, 'date' => sprintf('2026-09-%02d', $day), 'slot' => 'morning']);
        }
        foreach ([$lowWeightPartTime, $lowWeightBusy, $manager] as $employee) {
            AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-09-30', 'status' => 'approved']);
        }

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 0,
            'fair_distribution_weight' => 1,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();
        $this->actingAs($manager)->post('/schedules/2026-09/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['employee_id' => $lowWeightBusy->id, 'date' => '2026-08-31', 'slot' => 'evening']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $highWeightPartTime->id, 'date' => '2026-09-30', 'slot' => 'evening']);
    }

    public function test_auto_schedule_uses_negative_score_candidate_before_reporting_shortfall(): void
    {
        $dayOffEmployee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        AdHocDayOffRequest::create(['employee_id' => $dayOffEmployee->id, 'date' => '2026-08-01', 'status' => 'approved']);
        AdHocDayOffRequest::create(['employee_id' => $manager->id, 'date' => '2026-08-01', 'status' => 'approved']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 0,
            'fair_distribution_weight' => 1,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect()
            ->assertSessionMissing('auto_schedule_summary.shortfalls.0');

        $this->assertDatabaseHas('shifts', ['employee_id' => $dayOffEmployee->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $manager->id, 'date' => '2026-08-01', 'slot' => 'morning']);
    }

    public function test_auto_schedule_fair_distribution_weight_balances_monthly_shift_counts(): void
    {
        $minimumPartTime = Employee::factory()->create(['employee_type' => 'part_time']);
        $minimumBusy = Employee::factory()->create(['employee_type' => 'full_time']);
        $fairPartTime = Employee::factory()->create(['employee_type' => 'part_time']);
        $fairBusy = Employee::factory()->create(['employee_type' => 'full_time']);
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $minimumSchedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);
        $fairSchedule = Schedule::create(['month' => '2026-09-01', 'status' => 'draft']);

        Shift::create(['schedule_id' => $minimumSchedule->id, 'employee_id' => $minimumPartTime->id, 'date' => '2026-08-31', 'slot' => 'morning']);
        Shift::create(['schedule_id' => $fairSchedule->id, 'employee_id' => $fairPartTime->id, 'date' => '2026-09-30', 'slot' => 'morning']);

        for ($day = 1; $day <= 20; $day++) {
            Shift::create(['schedule_id' => $minimumSchedule->id, 'employee_id' => $minimumBusy->id, 'date' => sprintf('2026-08-%02d', $day), 'slot' => 'morning']);
            Shift::create(['schedule_id' => $fairSchedule->id, 'employee_id' => $fairBusy->id, 'date' => sprintf('2026-09-%02d', $day), 'slot' => 'morning']);
        }

        foreach ([$fairPartTime, $fairBusy, $manager] as $employee) {
            AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-08-31', 'status' => 'approved']);
        }
        foreach ([$minimumPartTime, $minimumBusy, $manager] as $employee) {
            AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-09-30', 'status' => 'approved']);
        }

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();
        $this->actingAs($manager)->post('/schedules/2026-09/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 0,
            'fair_distribution_weight' => 100,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['employee_id' => $minimumBusy->id, 'date' => '2026-08-31', 'slot' => 'evening']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $fairPartTime->id, 'date' => '2026-09-30', 'slot' => 'evening']);
    }

    public function test_auto_schedule_minimum_shifts_weight_favors_employee_below_monthly_floor(): void
    {
        $atFloor = Employee::factory()->create(['employee_type' => 'full_time']);
        $belowFloor = Employee::factory()->create(['employee_type' => 'full_time']);
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);

        foreach ([$atFloor, $manager] as $employee) {
            for ($day = 10; $day <= 20; $day++) {
                Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => sprintf('2026-08-%02d', $day), 'slot' => 'morning']);
            }
        }
        AdHocDayOffRequest::create(['employee_id' => $belowFloor->id, 'date' => '2026-08-01', 'status' => 'approved']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 0,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 11,
            'minimum_shifts_weight' => 100,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['employee_id' => $belowFloor->id, 'date' => '2026-08-01', 'slot' => 'morning']);
    }

    public function test_auto_schedule_minimum_shifts_score_does_not_go_negative_after_floor_is_met(): void
    {
        $aboveFloor = Employee::factory()->create(['employee_type' => 'full_time']);
        $atFloorPartTime = Employee::factory()->create(['employee_type' => 'part_time']);
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);

        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $atFloorPartTime->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        foreach ([$aboveFloor, $manager] as $employee) {
            for ($day = 10; $day <= 12; $day++) {
                Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => sprintf('2026-08-%02d', $day), 'slot' => 'morning']);
            }
        }

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 0,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 1,
            'minimum_shifts_weight' => 100,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['employee_id' => $aboveFloor->id, 'date' => '2026-08-01', 'slot' => 'evening']);
    }

    public function test_auto_schedule_understaffed_month_still_creates_best_effort_with_shortfalls(): void
    {
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $response = $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 3,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ]);

        $response->assertRedirect()->assertSessionHas('auto_schedule_summary.shortfalls.0', [
            'date' => '2026-08-01',
            'slot' => 'morning',
            'assigned' => 2,
            'minimum_headcount' => 3,
        ]);
        $this->assertDatabaseCount('shifts', 124);
    }

    public function test_auto_schedule_response_has_summary_created_count_and_shortfalls(): void
    {
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect()
            ->assertSessionHas('auto_schedule_summary.month', '2026-08')
            ->assertSessionHas('auto_schedule_summary.created_shift_count', 62)
            ->assertSessionHas('auto_schedule_summary.shortfalls', []);
    }

    public function test_auto_schedule_results_show_in_existing_schedule_admin_view(): void
    {
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->actingAs($manager)->get('/schedules/2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('schedule.status', 'draft')
                ->has('shifts', 62));
    }

    public function test_auto_schedule_draft_results_are_hidden_from_my_schedule(): void
    {
        $employee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->actingAs($employee)->get('/my-schedule?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('message', '尚無已發布班表')
                ->where('shifts', []));
    }

    public function test_auto_schedule_results_are_visible_after_publish(): void
    {
        $employee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();
        $this->actingAs($manager)->post('/schedules/2026-08/publish')->assertRedirect();

        $this->actingAs($employee)->get('/my-schedule?month=2026-08')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('message', null)
                ->has('shifts', 62));
    }

    public function test_auto_schedule_results_can_be_manually_adjusted_with_existing_shift_routes(): void
    {
        $employee = Employee::factory()->create();
        $extra = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->actingAs($manager)->post('/schedules/2026-08/shifts', [
            'date' => '2026-08-01',
            'slot' => 'morning',
            'employee_id' => $extra->id,
        ])->assertRedirect();

        $shift = Shift::where('employee_id', $employee->id)->firstOrFail();
        $this->actingAs($manager)->delete("/schedules/2026-08/shifts/{$shift->id}")->assertRedirect();

        $this->assertDatabaseHas('shifts', ['employee_id' => $extra->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        $this->assertDatabaseMissing('shifts', ['id' => $shift->id]);
    }

    public function test_auto_schedule_is_additive_and_preserves_existing_shifts(): void
    {
        $existingEmployee = Employee::factory()->create();
        $newEmployee = Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);
        $existing = Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $existingEmployee->id, 'date' => '2026-08-01', 'slot' => 'morning']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 100,
            'fair_distribution_weight' => 0,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertDatabaseHas('shifts', ['id' => $existing->id, 'employee_id' => $existingEmployee->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        $this->assertDatabaseHas('shifts', ['employee_id' => $newEmployee->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        $this->assertSame(2, Shift::whereDate('date', '2026-08-01')->where('slot', 'morning')->count());
    }

    public function test_auto_schedule_rejects_published_schedule_without_changes(): void
    {
        $employee = Employee::factory()->create();
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);
        $shift = Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => '2026-08-01', 'slot' => 'morning']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 2,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertSessionHasErrors('schedule');

        $this->assertDatabaseHas('shifts', ['id' => $shift->id, 'employee_id' => $employee->id, 'date' => '2026-08-01', 'slot' => 'morning']);
        $this->assertDatabaseCount('shifts', 1);
    }

    public function test_auto_schedule_does_not_create_suggestion_storage(): void
    {
        Employee::factory()->create();
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->post('/schedules/2026-08/auto-suggest', [
            'minimum_headcount' => 1,
            'minimum_headcount_weight' => 70,
            'fair_distribution_weight' => 30,
            'minimum_monthly_shifts' => 0,
            'minimum_shifts_weight' => 0,
        ])->assertRedirect();

        $this->assertFalse(Schema::hasTable('auto_schedule_suggestions'));
        $this->assertFalse(Schema::hasTable('auto_schedule_suggestion_scores'));
    }
}
