<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_appearance_settings_page_is_removed_because_the_app_is_light_only()
    {
        $this->actingAs(User::factory()->create());

        $this->get('/settings/appearance')->assertNotFound();
    }
}
