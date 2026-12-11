<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MandiRatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_bihar_mandi_reference_uses_fallback_data_and_reports_its_source(): void
    {
        config(['services.data_gov_in.key' => null]);
        Http::fake([
            'api.dharun.dev/*' => Http::response([
                'data' => [
                    [
                        'commodity' => 'Wheat',
                        'variety' => 'Common',
                        'market' => 'Barbigha',
                        'district' => 'Sheikhpura',
                        'min_price' => 2100,
                        'max_price' => 2500,
                        'modal_price' => 2300,
                        'date' => '2026-12-11',
                    ],
                ],
                'meta' => [
                    'source' => [
                        'url' => 'https://www.data.gov.in/resource/9ef84268-d588-465a-a308-a864a43d0070',
                        'retrieved' => '2026-12-11T04:40:17Z',
                        'attribution' => 'Agmarknet mandi prices published on data.gov.in.',
                    ],
                ],
            ]),
        ]);

        $this->getJson('/api/rates/bihar/reference?commodity=Wheat&district=Sheikhpura')
            ->assertOk()
            ->assertJsonPath('reference_price', 2300)
            ->assertJsonPath('floor_price', 2100)
            ->assertJsonPath('mandi_market', 'Barbigha')
            ->assertJsonPath('source', 'data.gov.in (Agmarknet via api.dharun.dev)')
            ->assertJsonPath('retrieved_at', '2026-12-11T04:40:17Z');
    }

    public function test_reference_endpoint_requires_a_commodity(): void
    {
        $this->getJson('/api/rates/bihar/reference')->assertUnprocessable();
    }

    public function test_homepage_and_farmer_form_show_editable_mandi_price_guidance(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('मॉडल दर');

        $farmer = User::factory()->create(['role' => 'farmer']);

        $this->actingAs($farmer)
            ->get('/listings/create')
            ->assertOk()
            ->assertSee('Use suggested mandi price')
            ->assertSee('/js/listing-price.js');
    }
}
