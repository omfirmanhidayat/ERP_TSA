<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_the_front_page_leads_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect('/login');
    }
}
