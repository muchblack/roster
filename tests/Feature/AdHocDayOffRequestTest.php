<?php

namespace Tests\Feature;

use App\Models\AdHocDayOffRequest;
use App\Models\Employee;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
