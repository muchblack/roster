<?php

namespace Tests\Feature;

use App\Models\ConflictPair;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
