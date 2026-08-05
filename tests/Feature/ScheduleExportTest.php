<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Schedule;
use App\Models\Shift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_export_schedule(): void
    {
        $this->get('/schedules/2026-08/export')->assertRedirect('/login');
    }

    public function test_non_manager_cannot_export_schedule(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);

        $this->actingAs($employee)->get('/schedules/2026-08/export')->assertForbidden();
    }

    public function test_manager_cannot_export_missing_or_draft_schedule(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);

        $this->actingAs($manager)->get('/schedules/2026-08/export')->assertNotFound();

        Schedule::create(['month' => '2026-08-01', 'status' => 'draft']);

        $this->actingAs($manager)->get('/schedules/2026-08/export')->assertNotFound();
    }

    public function test_manager_can_export_published_schedule_with_csv_headers_and_header_row(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);

        $response = $this->actingAs($manager)->get('/schedules/2026-08/export');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=schedule-2026-08.csv', $response->headers->get('Content-Disposition'));
        $this->assertSame(['員工姓名', '日期', '班次'], str_getcsv(trim($response->streamedContent())));
    }

    public function test_export_csv_contains_one_row_per_shift_with_chinese_slot_labels(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create(['name' => '王小明']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $employee->id, 'date' => '2026-08-16', 'slot' => 'evening']);

        $rows = $this->csvRows($this->actingAs($manager)->get('/schedules/2026-08/export')->streamedContent());

        $this->assertSame(['員工姓名', '日期', '班次'], $rows[0]);
        $this->assertSame(['王小明', '2026-08-15', '早班'], $rows[1]);
        $this->assertSame(['王小明', '2026-08-16', '晚班'], $rows[2]);
        $this->assertCount(3, $rows);
    }

    public function test_export_csv_rows_are_ordered_by_date_slot_and_employee_name(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $zEmployee = Employee::factory()->create(['name' => '趙大同']);
        $aEmployee = Employee::factory()->create(['name' => '林小美']);
        $schedule = Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $zEmployee->id, 'date' => '2026-08-16', 'slot' => 'evening']);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $zEmployee->id, 'date' => '2026-08-15', 'slot' => 'evening']);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $zEmployee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        Shift::create(['schedule_id' => $schedule->id, 'employee_id' => $aEmployee->id, 'date' => '2026-08-15', 'slot' => 'morning']);

        $rows = $this->csvRows($this->actingAs($manager)->get('/schedules/2026-08/export')->streamedContent());

        $this->assertSame([
            ['員工姓名', '日期', '班次'],
            ['林小美', '2026-08-15', '早班'],
            ['趙大同', '2026-08-15', '早班'],
            ['趙大同', '2026-08-15', '晚班'],
            ['趙大同', '2026-08-16', '晚班'],
        ], $rows);
    }

    public function test_export_excludes_other_schedules_and_allows_empty_published_schedule(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $employee = Employee::factory()->create(['name' => '王小明']);
        $published = Schedule::create(['month' => '2026-08-01', 'status' => 'published', 'published_at' => now()]);
        $otherMonth = Schedule::create(['month' => '2026-09-01', 'status' => 'published', 'published_at' => now()]);
        $draft = Schedule::create(['month' => '2026-10-01', 'status' => 'draft']);
        Schedule::create(['month' => '2026-11-01', 'status' => 'published', 'published_at' => now()]);
        Shift::create(['schedule_id' => $published->id, 'employee_id' => $employee->id, 'date' => '2026-08-15', 'slot' => 'morning']);
        Shift::create(['schedule_id' => $otherMonth->id, 'employee_id' => $employee->id, 'date' => '2026-09-15', 'slot' => 'morning']);
        Shift::create(['schedule_id' => $draft->id, 'employee_id' => $employee->id, 'date' => '2026-10-15', 'slot' => 'morning']);

        $augustRows = $this->csvRows($this->actingAs($manager)->get('/schedules/2026-08/export')->streamedContent());
        $emptyRows = $this->csvRows($this->actingAs($manager)->get('/schedules/2026-11/export')->streamedContent());

        $this->assertSame([
            ['員工姓名', '日期', '班次'],
            ['王小明', '2026-08-15', '早班'],
        ], $augustRows);
        $this->assertSame([['員工姓名', '日期', '班次']], $emptyRows);
    }

    private function csvRows(string $csv): array
    {
        return array_map('str_getcsv', explode("\n", trim($csv)));
    }
}
