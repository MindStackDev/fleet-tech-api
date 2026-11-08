<?php

declare(strict_types=1);

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Models\Vehicle;
use Tests\TestCase;

final class TelematicsApiTest extends TestCase
{
    public function test_can_fetch_hardware_stock_and_available_items(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/telematics/stock');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'metrics' => [
                        'gps_total',
                        'gps_available',
                        'sims_total',
                        'sims_available',
                    ],
                    'stock' => [
                        'gps',
                        'sims',
                        'fuel_sensors',
                        'mdvrs',
                    ],
                    'available_for_assignment' => [
                        'gps',
                        'sims',
                        'fuel_sensors',
                        'mdvrs',
                    ],
                ],
            ]);
    }

    public function test_can_list_telematics_inventory_and_metrics(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();

        $response = $this->actingAs($user)
            ->getJson('/api/v1/telematics');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'metrics' => [
                        'total_tracked',
                        'online_gps',
                        'calibrated_fuel',
                        'active_mdvr',
                        'active_panic',
                    ],
                    'vehicles' => [
                        '*' => [
                            'vehicle_id',
                            'plate_number',
                            'brand',
                            'model',
                            'type',
                            'telematics' => [
                                'gps',
                                'fuel_sensor',
                                'mdvr',
                                'panic_button',
                                'relay',
                            ],
                        ],
                    ],
                ],
            ]);
    }

    public function test_can_assign_or_update_telematics_hardware(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();
        $vehicle = Vehicle::where('plate_number', 'ABC-101')->firstOrFail();

        $response = $this->actingAs($user)
            ->postJson("/api/v1/telematics/{$vehicle->id}/assign", [
                'gps_model' => 'Teltonika FMC130 4G LTE',
                'gps_imei' => '869201948201948',
                'sim_number' => '+51 984 555 444',
                'sim_operator' => 'Claro IoT',
                'fuel_sensor_installed' => true,
                'fuel_sensor_model' => 'Escort TD-BLE',
                'mdvr_installed' => true,
                'mdvr_model' => 'Howen Hero-ME40',
                'mdvr_channels' => 4,
                'notes' => 'Instalación y calibración completa en bahía 04.',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.telematics.gps.model', 'Teltonika FMC130 4G LTE')
            ->assertJsonPath('data.telematics.gps.imei', '869201948201948');
    }

    public function test_can_run_telematics_ping_diagnostic(): void
    {
        $user = User::where('email', 'admin@fleettech.pe')->firstOrFail();
        $vehicle = Vehicle::where('plate_number', 'ABC-101')->firstOrFail();

        $response = $this->actingAs($user)
            ->postJson("/api/v1/telematics/{$vehicle->id}/ping");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.plate_number', 'ABC-101')
            ->assertJsonStructure([
                'success',
                'data' => [
                    'vehicle_id',
                    'plate_number',
                    'imei',
                    'satellite_fix',
                    'gsm_signal',
                    'backup_battery',
                    'main_power_voltage',
                    'ignition_state',
                    'fuel_sensor_reading',
                    'latency_ms',
                    'status',
                ],
            ]);
    }
}
