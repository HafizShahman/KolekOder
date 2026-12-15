<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeRedirectTest extends TestCase
{
    public function test_the_api_home_page_sends_people_to_the_app(): void
    {
        config(['app.frontend_url' => 'https://kolekoder.netlify.app']);

        $this->get('/')->assertRedirect('https://kolekoder.netlify.app');
    }

    public function test_without_a_separate_app_address_it_describes_the_api(): void
    {
        config(['app.frontend_url' => url('/')]);

        $this->get('/')->assertOk()->assertJsonStructure(['name', 'api']);
    }
}
