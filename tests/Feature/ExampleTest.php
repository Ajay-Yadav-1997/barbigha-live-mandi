<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A basic test example.
     */
    public function test_the_homepage_displays_the_bihar_local_live_mandi_site(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Bihar Local Live Mandi')
            ->assertSee('डिजिटल मंडी • स्मार्ट बाज़ार • समृद्ध बिहार')
            ->assertSee('/js/live-mandi.js')
            ->assertSee('बिहार के मंडी भाव')
            ->assertSee('अपनी फसल सूचीबद्ध करें');
    }
}
