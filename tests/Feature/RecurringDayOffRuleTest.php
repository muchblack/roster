<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\RecurringDayOffRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecurringDayOffRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_create_recurring_day_off_rule(): void
    {
        $this->post('/day-offs/recurring', [
            'mode' => 'weekly',
            'weekday' => 1,
        ])->assertRedirect('/login');
    }

    public function test_employee_can_create_weekly_recurring_day_off_rule(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/recurring', [
            'mode' => 'weekly',
            'weekday' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('recurring_day_off_rules', [
            'employee_id' => $employee->id,
            'mode' => 'weekly',
            'weekday' => 1,
            'day_of_month' => null,
        ]);
    }

    public function test_employee_can_create_monthly_recurring_day_off_rule(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/recurring', [
            'mode' => 'monthly',
            'day_of_month' => 15,
        ])->assertRedirect();

        $this->assertDatabaseHas('recurring_day_off_rules', [
            'employee_id' => $employee->id,
            'mode' => 'monthly',
            'weekday' => null,
            'day_of_month' => 15,
        ]);
    }

    public function test_monthly_recurring_day_off_rolls_to_last_day_for_short_months(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/recurring', [
            'mode' => 'monthly',
            'day_of_month' => 31,
        ])->assertRedirect();

        $rule = RecurringDayOffRule::firstOrFail();

        $this->assertSame('2027-02-28', $rule->dateForMonth(2027, 2));
        $this->assertSame('2028-02-29', $rule->dateForMonth(2028, 2));
    }

    public function test_weekly_recurring_day_off_requires_weekday_only(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/recurring', [
            'mode' => 'weekly',
        ])->assertSessionHasErrors('weekday');

        $this->actingAs($employee)->post('/day-offs/recurring', [
            'mode' => 'weekly',
            'weekday' => 1,
            'day_of_month' => 15,
        ])->assertSessionHasErrors('day_of_month');

        $this->assertDatabaseCount('recurring_day_off_rules', 0);
    }

    public function test_monthly_recurring_day_off_requires_day_of_month_only(): void
    {
        $employee = Employee::factory()->create();

        $this->actingAs($employee)->post('/day-offs/recurring', [
            'mode' => 'monthly',
        ])->assertSessionHasErrors('day_of_month');

        $this->actingAs($employee)->post('/day-offs/recurring', [
            'mode' => 'monthly',
            'weekday' => 1,
            'day_of_month' => 15,
        ])->assertSessionHasErrors('weekday');

        $this->assertDatabaseCount('recurring_day_off_rules', 0);
    }

    public function test_owner_can_delete_recurring_day_off_rule(): void
    {
        $employee = Employee::factory()->create();
        $rule = RecurringDayOffRule::create([
            'employee_id' => $employee->id,
            'mode' => 'weekly',
            'weekday' => 1,
        ]);

        $this->actingAs($employee)->delete("/day-offs/recurring/{$rule->id}")->assertRedirect();

        $this->assertDatabaseMissing('recurring_day_off_rules', ['id' => $rule->id]);
    }

    public function test_guest_and_non_owner_cannot_delete_recurring_day_off_rule(): void
    {
        $owner = Employee::factory()->create();
        $other = Employee::factory()->create();
        $rule = RecurringDayOffRule::create([
            'employee_id' => $owner->id,
            'mode' => 'weekly',
            'weekday' => 1,
        ]);

        $this->delete("/day-offs/recurring/{$rule->id}")->assertRedirect('/login');
        $this->actingAs($other)->delete("/day-offs/recurring/{$rule->id}")->assertForbidden();

        $this->assertDatabaseHas('recurring_day_off_rules', ['id' => $rule->id]);
    }
}
