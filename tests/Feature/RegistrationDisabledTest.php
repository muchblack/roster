<?php

namespace Tests\Feature;

use Tests\TestCase;

class RegistrationDisabledTest extends TestCase
{
    public function test_registration_routes_do_not_exist(): void
    {
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
    }
}
