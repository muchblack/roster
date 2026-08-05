<?php

namespace Tests\Feature;

use App\Models\ConflictPair;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ConflictPairTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_create_conflict_pair(): void
    {
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();

        $this->post('/conflict-pairs', [
            'employee_a_id' => $a->id,
            'employee_b_id' => $b->id,
        ])->assertRedirect('/login');
    }

    public function test_guest_cannot_view_conflict_pairs(): void
    {
        $this->get('/conflict-pairs')->assertRedirect('/login');
    }

    public function test_non_manager_cannot_create_conflict_pair(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();

        $this->actingAs($employee)->post('/conflict-pairs', [
            'employee_a_id' => $a->id,
            'employee_b_id' => $b->id,
        ])->assertForbidden();
    }

    public function test_non_manager_cannot_view_conflict_pairs(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);

        $this->actingAs($employee)->get('/conflict-pairs')->assertForbidden();
    }

    public function test_manager_can_view_conflict_pairs_with_employee_names_and_employee_list(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $a = Employee::factory()->create(['name' => '王小明']);
        $b = Employee::factory()->create(['name' => '林小美']);
        $c = Employee::factory()->create(['name' => '陳大同']);
        $pair = ConflictPair::create(['employee_a_id' => $a->id, 'employee_b_id' => $b->id]);

        $this->actingAs($manager)->get('/conflict-pairs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ConflictPairs')
                ->has('conflictPairs', 1)
                ->where('conflictPairs.0.id', $pair->id)
                ->where('conflictPairs.0.employee_a_id', $a->id)
                ->where('conflictPairs.0.employee_a_name', '王小明')
                ->where('conflictPairs.0.employee_b_id', $b->id)
                ->where('conflictPairs.0.employee_b_name', '林小美')
                ->has('employees', 4)
                ->where('employees.0.id', $manager->id)
                ->where('employees.0.name', $manager->name)
                ->where('employees.0.employee_type', 'manager')
                ->where('employees.3.id', $c->id)
                ->where('employees.3.name', '陳大同')
                ->where('employees.3.employee_type', $c->employee_type));
    }

    public function test_manager_can_create_normalized_conflict_pair(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();

        $this->actingAs($manager)->post('/conflict-pairs', [
            'employee_a_id' => $b->id,
            'employee_b_id' => $a->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('conflict_pairs', [
            'employee_a_id' => min($a->id, $b->id),
            'employee_b_id' => max($a->id, $b->id),
        ]);
    }

    public function test_conflict_pair_validation_keeps_database_unchanged(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();
        ConflictPair::create(['employee_a_id' => min($a->id, $b->id), 'employee_b_id' => max($a->id, $b->id)]);

        $this->actingAs($manager)->post('/conflict-pairs', [
            'employee_a_id' => $a->id,
            'employee_b_id' => $a->id,
        ])->assertSessionHasErrors('employee_b_id');

        $this->actingAs($manager)->post('/conflict-pairs', [
            'employee_a_id' => 999999,
            'employee_b_id' => $b->id,
        ])->assertSessionHasErrors('employee_a_id');

        $this->actingAs($manager)->post('/conflict-pairs', [
            'employee_a_id' => $b->id,
            'employee_b_id' => $a->id,
        ])->assertSessionHasErrors('employee_a_id');

        $this->assertDatabaseCount('conflict_pairs', 1);
    }

    public function test_guest_cannot_delete_conflict_pair(): void
    {
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();
        $pair = ConflictPair::create(['employee_a_id' => min($a->id, $b->id), 'employee_b_id' => max($a->id, $b->id)]);

        $this->delete("/conflict-pairs/{$pair->id}")->assertRedirect('/login');
        $this->assertDatabaseHas('conflict_pairs', ['id' => $pair->id]);
    }

    public function test_non_manager_cannot_delete_conflict_pair(): void
    {
        $employee = Employee::factory()->create(['employee_type' => 'full_time']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();
        $pair = ConflictPair::create(['employee_a_id' => min($a->id, $b->id), 'employee_b_id' => max($a->id, $b->id)]);

        $this->actingAs($employee)->delete("/conflict-pairs/{$pair->id}")->assertForbidden();
        $this->assertDatabaseHas('conflict_pairs', ['id' => $pair->id]);
    }

    public function test_manager_can_delete_conflict_pair(): void
    {
        $manager = Employee::factory()->create(['employee_type' => 'manager']);
        $a = Employee::factory()->create();
        $b = Employee::factory()->create();
        $pair = ConflictPair::create(['employee_a_id' => min($a->id, $b->id), 'employee_b_id' => max($a->id, $b->id)]);

        $this->actingAs($manager)->delete("/conflict-pairs/{$pair->id}")->assertRedirect();
        $this->assertDatabaseMissing('conflict_pairs', ['id' => $pair->id]);
    }
}
