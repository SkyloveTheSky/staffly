<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_installation_routes_are_not_registered(): void
    {
        $this->get('/install')->assertNotFound();
        $this->post('/install')->assertNotFound();
        $this->get('/install/complete')->assertNotFound();
    }
}
