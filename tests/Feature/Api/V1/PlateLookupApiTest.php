<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Tests\TestCase;

final class PlateLookupApiTest extends TestCase
{
    public function test_can_lookup_plate_without_auth_token(): void
    {
        $response = $this->getJson('/api/v1/fleet/plate-lookup/Z5G896');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plate_number', 'Z5G-896')
            ->assertJsonPath('data.brand', 'Volvo');
    }

    public function test_can_lookup_existing_vehicle_by_plate(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/fleet/plate-lookup/ABC-101');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plate_number', 'ABC-101')
            ->assertJsonPath('data.brand', 'Volvo')
            ->assertJsonPath('data.model', 'FH 540 Globetrotter');
    }

    public function test_can_lookup_plate_without_hyphen(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/fleet/plate-lookup/ABC123');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plate_number', 'ABC-123')
            ->assertJsonPath('data.brand', 'Toyota')
            ->assertJsonPath('data.model', 'Hilux 4x4');
    }

    public function test_can_lookup_custom_or_regional_plate_like_z5g896(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/fleet/plate-lookup/Z5G896');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plate_number', 'Z5G-896')
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'plate_number',
                    'clean_plate',
                    'brand',
                    'model',
                    'year',
                    'vin',
                    'color',
                    'vehicle_type_id',
                    'suggested_type',
                    'source',
                ],
            ]);
    }

    public function test_validates_invalid_plate_format(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/fleet/plate-lookup/12');

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }
}
