<?php

namespace Tests\Feature;

use App\Models\AdHocDayOffRequest;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftSwapRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PendingReviewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_ad_hoc_day_off_review_queue_requires_manager(): void
    {
        $employee = Employee::factory()->create();

        $this->get('/day-offs/ad-hoc')->assertRedirect('/login');
        $this->actingAs($employee)->get('/day-offs/ad-hoc')->assertForbidden();
    }

    public function test_manager_sees_only_pending_ad_hoc_day_off_requests_with_employee_names(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create(['name' => '王小明']);
        $pending = AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-08-15', 'status' => 'pending']);
        AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-08-16', 'status' => 'approved']);
        AdHocDayOffRequest::create(['employee_id' => $employee->id, 'date' => '2026-08-17', 'status' => 'rejected']);

        $this->actingAs($manager)->get('/day-offs/ad-hoc')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PendingReviews')
                ->has('adHocDayOffRequests', 1)
                ->where('adHocDayOffRequests.0.id', $pending->id)
                ->where('adHocDayOffRequests.0.employee_id', $employee->id)
                ->where('adHocDayOffRequests.0.employee_name', '王小明')
                ->where('adHocDayOffRequests.0.date', '2026-08-15'));
    }

    public function test_shift_swap_review_queue_requires_manager(): void
    {
        $employee = Employee::factory()->create();

        $this->get('/shift-swaps')->assertRedirect('/login');
        $this->actingAs($employee)->get('/shift-swaps')->assertForbidden();
    }

    public function test_manager_sees_only_pending_shift_swap_requests_with_target_details(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create(['name' => '林小美']);
        $colleague = Employee::factory()->create();
        $source = $this->shiftFor($employee, '2026-08-15', 'morning');
        $target = $this->shiftFor($colleague, '2026-08-16', 'evening');
        $pendingSwap = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'swap',
            'target_shift_id' => $target->id,
            'status' => 'pending',
        ]);
        $pendingReassign = ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-20',
            'target_slot' => 'evening',
            'status' => 'pending',
        ]);
        ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-21',
            'target_slot' => 'morning',
            'status' => 'approved',
        ]);
        ShiftSwapRequest::create([
            'requesting_employee_id' => $employee->id,
            'source_shift_id' => $source->id,
            'mode' => 'reassign',
            'target_date' => '2026-08-22',
            'target_slot' => 'morning',
            'status' => 'rejected',
        ]);

        $this->actingAs($manager)->get('/shift-swaps')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('PendingReviews')
                ->has('shiftSwapRequests', 2)
                ->where('shiftSwapRequests.0.id', $pendingSwap->id)
                ->where('shiftSwapRequests.0.mode', 'swap')
                ->where('shiftSwapRequests.0.requesting_employee_name', '林小美')
                ->where('shiftSwapRequests.0.source.date', '2026-08-15')
                ->where('shiftSwapRequests.0.source.slot', 'morning')
                ->where('shiftSwapRequests.0.target.date', '2026-08-16')
                ->where('shiftSwapRequests.0.target.slot', 'evening')
                ->where('shiftSwapRequests.1.id', $pendingReassign->id)
                ->where('shiftSwapRequests.1.mode', 'reassign')
                ->where('shiftSwapRequests.1.target.date', '2026-08-20')
                ->where('shiftSwapRequests.1.target.slot', 'evening'));
    }

    private function shiftFor(Employee $employee, string $date, string $slot): Shift
    {
        $schedule = Schedule::firstOrCreate(
            ['month' => substr($date, 0, 7).'-01'],
            ['status' => 'published', 'published_at' => now()],
        );

        return Shift::create([
            'schedule_id' => $schedule->id,
            'employee_id' => $employee->id,
            'date' => $date,
            'slot' => $slot,
        ]);
    }
}
