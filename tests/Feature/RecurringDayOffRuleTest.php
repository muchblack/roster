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
}
