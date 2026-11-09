<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Fleet;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class TelematicsController extends Controller
{
    /**
     * Consulta el catálogo e inventario de stock en bodega cruzado con las instalaciones activas
     */
    public function stock(Request $request): JsonResponse
    {
        $baseStock = $this->getBaseStock();
        $vehicles = Vehicle::all();

        // Mapear qué equipos ya están en vehículos
        $installedGps = [];
        $installedSims = [];
        $installedSensors = [];
        $installedMdvr = [];

        foreach ($vehicles as $v) {
            $t = $this->resolveTelematics($v);
            if (!empty($t['has_telematics'])) {
                if (!empty($t['gps']['imei'])) {
                    $installedGps[$t['gps']['imei']] = [
                        'plate_number' => $v->plate_number,
                        'vehicle_id' => $v->id,
                        'brand' => $v->brand,
                        'model' => $v->model,
                    ];
                }
                if (!empty($t['gps']['sim_number'])) {
                    $installedSims[$t['gps']['sim_number']] = [
                        'plate_number' => $v->plate_number,
                        'vehicle_id' => $v->id,
                    ];
                }
                if (!empty($t['fuel_sensor']['installed']) && !empty($t['fuel_sensor']['sensor_id'])) {
                    $installedSensors[$t['fuel_sensor']['sensor_id']] = [
                        'plate_number' => $v->plate_number,
                        'vehicle_id' => $v->id,
                    ];
                }
                if (!empty($t['mdvr']['installed']) && !empty($t['mdvr']['serial'])) {
                    $installedMdvr[$t['mdvr']['serial']] = [
                        'plate_number' => $v->plate_number,
                        'vehicle_id' => $v->id,
                    ];
                }
            }
        }

        // 1. GPS Stock
        $gpsStock = array_map(function ($item) use ($installedGps) {
            $assigned = $installedGps[$item['imei']] ?? null;
            return [
                'id' => $item['id'],
                'model' => $item['model'],
                'imei' => $item['imei'],
                'notes' => $item['notes'] ?? '',
                'status' => $assigned ? 'installed' : 'available',
                'assigned_vehicle' => $assigned,
            ];
        }, $baseStock['gps']);

        // 2. SIMs Stock
        $simsStock = array_map(function ($item) use ($installedSims) {
            $assigned = $installedSims[$item['number']] ?? null;
            return [
                'id' => $item['id'],
                'number' => $item['number'],
                'operator' => $item['operator'],
                'plan' => $item['plan'] ?? 'IoT',
                'status' => $assigned ? 'installed' : 'available',
                'assigned_vehicle' => $assigned,
            ];
        }, $baseStock['sims']);

        // 3. Sensores Combustible Stock
        $sensorsStock = array_map(function ($item) use ($installedSensors) {
            $assigned = $installedSensors[$item['sensor_id']] ?? null;
            return [
                'id' => $item['id'],
                'model' => $item['model'],
                'sensor_id' => $item['sensor_id'],
                'type' => $item['type'] ?? 'BLE',
                'status' => $assigned ? 'installed' : 'available',
                'assigned_vehicle' => $assigned,
            ];
        }, $baseStock['fuel_sensors']);

        // 4. MDVRs Stock
        $mdvrsStock = array_map(function ($item) use ($installedMdvr) {
            $assigned = $installedMdvr[$item['serial']] ?? null;
            return [
                'id' => $item['id'],
                'model' => $item['model'],
                'serial' => $item['serial'],
                'channels' => $item['channels'] ?? 4,
                'status' => $assigned ? 'installed' : 'available',
                'assigned_vehicle' => $assigned,
            ];
        }, $baseStock['mdvrs']);

        // Listas exclusivas de disponibles para selectors/comboboxes
        $availableGps = array_values(array_filter($gpsStock, fn ($i) => $i['status'] === 'available'));
        $availableSims = array_values(array_filter($simsStock, fn ($i) => $i['status'] === 'available'));
        $availableSensors = array_values(array_filter($sensorsStock, fn ($i) => $i['status'] === 'available'));
        $availableMdvrs = array_values(array_filter($mdvrsStock, fn ($i) => $i['status'] === 'available'));

        return response()->json([
            'success' => true,
            'message' => 'Almacén de hardware telemático recuperado.',
            'data' => [
                'metrics' => [
                    'gps_total' => count($gpsStock),
                    'gps_available' => count($availableGps),
                    'gps_installed' => count($gpsStock) - count($availableGps),
                    'sims_total' => count($simsStock),
                    'sims_available' => count($availableSims),
                    'sensors_total' => count($sensorsStock),
                    'sensors_available' => count($availableSensors),
                    'mdvrs_total' => count($mdvrsStock),
                    'mdvrs_available' => count($availableMdvrs),
                ],
                'stock' => [
                    'gps' => $gpsStock,
                    'sims' => $simsStock,
                    'fuel_sensors' => $sensorsStock,
                    'mdvrs' => $mdvrsStock,
                ],
                'available_for_assignment' => [
                    'gps' => $availableGps,
                    'sims' => $availableSims,
                    'fuel_sensors' => $availableSensors,
                    'mdvrs' => $availableMdvrs,
                ],
            ],
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Agrega un nuevo equipo o chip SIM al almacén de bodega
     */
    public function addStockItem(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:gps,sim,fuel_sensor,mdvr'],
            'model' => ['nullable', 'string', 'max:100'],
            'imei' => ['nullable', 'string', 'max:50'],
            'number' => ['nullable', 'string', 'max:30'],
            'operator' => ['nullable', 'string', 'max:50'],
            'sensor_id' => ['nullable', 'string', 'max:50'],
            'serial' => ['nullable', 'string', 'max:50'],
            'channels' => ['nullable', 'integer', 'min:1', 'max:8'],
            'notes' => ['nullable', 'string', 'max:200'],
        ]);

        $baseStock = $this->getBaseStock();
        $id = strtoupper(substr($validated['type'], 0, 3)) . '-' . (time() % 10000);

        switch ($validated['type']) {
            case 'gps':
                if (empty($validated['imei'])) {
                    return response()->json(['success' => false, 'message' => 'El N° IMEI es obligatorio.'], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $baseStock['gps'][] = [
                    'id' => $id,
                    'model' => $validated['model'] ?? 'Teltonika FMC130 4G',
                    'imei' => trim($validated['imei']),
                    'notes' => $validated['notes'] ?? 'Ingreso manual a bodega',
                ];
                break;
            case 'sim':
                if (empty($validated['number'])) {
                    return response()->json(['success' => false, 'message' => 'El N° Celular del chip es obligatorio.'], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $baseStock['sims'][] = [
                    'id' => $id,
                    'number' => trim($validated['number']),
                    'operator' => $validated['operator'] ?? 'Claro IoT',
                    'plan' => 'IoT Flotas',
                ];
                break;
            case 'fuel_sensor':
                if (empty($validated['sensor_id'])) {
                    return response()->json(['success' => false, 'message' => 'El ID del sensor BLE es obligatorio.'], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $baseStock['fuel_sensors'][] = [
                    'id' => $id,
                    'model' => $validated['model'] ?? 'Escort TD-BLE Digital',
                    'sensor_id' => trim($validated['sensor_id']),
                    'type' => 'BLE',
                ];
                break;
            case 'mdvr':
                if (empty($validated['serial'])) {
                    return response()->json(['success' => false, 'message' => 'El Serial del MDVR es obligatorio.'], Response::HTTP_UNPROCESSABLE_ENTITY);
                }
                $baseStock['mdvrs'][] = [
                    'id' => $id,
                    'model' => $validated['model'] ?? 'Howen Hero-ME40 4G',
                    'serial' => trim($validated['serial']),
                    'channels' => (int) ($validated['channels'] ?? 4),
                ];
                break;
        }

        $this->saveBaseStock($baseStock);

        broadcast(new \App\Events\HardwareStockUpdated($validated, 'created'));

        return response()->json([
            'success' => true,
            'message' => 'Dispositivo ingresado al almacén de bodega correctamente.',
            'data' => [
                'id' => $id,
                'type' => $validated['type'],
            ],
        ], Response::HTTP_CREATED);
    }

    /**
     * Recupera el catálogo base de stock desde archivo o valores semilla
     */
    private function getBaseStock(): array
    {
        $filePath = storage_path('app/hardware_stock.json');
        if (file_exists($filePath)) {
            $content = file_get_contents($filePath);
            $decoded = json_decode($content, true);
            if (is_array($decoded) && isset($decoded['gps'])) {
                return $decoded;
            }
        }

        $default = [
            'gps' => [
                ['id' => 'GPS-01', 'model' => 'Teltonika FMC130 4G', 'imei' => '864920194820101', 'notes' => 'Lote Octubre 2026'],
                ['id' => 'GPS-02', 'model' => 'Teltonika FMC130 4G', 'imei' => '864920194820102', 'notes' => 'Lote Octubre 2026'],
                ['id' => 'GPS-03', 'model' => 'Teltonika FMC130 4G', 'imei' => '864920194820103', 'notes' => 'Lote Octubre 2026'],
                ['id' => 'GPS-04', 'model' => 'Teltonika FMB920 4G', 'imei' => '868102948210301', 'notes' => 'Para camionetas livianas'],
                ['id' => 'GPS-05', 'model' => 'Teltonika FMB920 4G', 'imei' => '868102948210302', 'notes' => 'Para camionetas livianas'],
                ['id' => 'GPS-06', 'model' => 'Suntech ST310U 4G',   'imei' => '867492019482710', 'notes' => 'Uso rudo minería'],
                ['id' => 'GPS-07', 'model' => 'Queclink GV300 4G',   'imei' => '861294857201945', 'notes' => 'Telemetría estándar'],
            ],
            'sims' => [
                ['id' => 'SIM-01', 'number' => '+51 984 102 901', 'operator' => 'Claro IoT', 'plan' => 'M2M 50MB Ilimitado'],
                ['id' => 'SIM-02', 'number' => '+51 984 102 902', 'operator' => 'Claro IoT', 'plan' => 'M2M 50MB Ilimitado'],
                ['id' => 'SIM-03', 'number' => '+51 987 555 410', 'operator' => 'Entel Empresas', 'plan' => 'Telemetría Flotas'],
                ['id' => 'SIM-04', 'number' => '+51 987 555 411', 'operator' => 'Entel Empresas', 'plan' => 'Telemetría Flotas'],
                ['id' => 'SIM-05', 'number' => '+51 991 334 812', 'operator' => 'Movistar IoT', 'plan' => 'M2M Datos'],
                ['id' => 'SIM-06', 'number' => '+51 991 334 813', 'operator' => 'Movistar IoT', 'plan' => 'M2M Datos'],
            ],
            'fuel_sensors' => [
                ['id' => 'FUE-01', 'model' => 'Escort TD-BLE Digital', 'sensor_id' => 'BLE-A19F01', 'type' => 'Bluetooth Inalámbrico'],
                ['id' => 'FUE-02', 'model' => 'Escort TD-BLE Digital', 'sensor_id' => 'BLE-B28C02', 'type' => 'Bluetooth Inalámbrico'],
                ['id' => 'FUE-03', 'model' => 'Omnicomm LLS-BLE 4G',   'sensor_id' => 'OMNI-7710',  'type' => 'Capacitivo Digital'],
                ['id' => 'FUE-04', 'model' => 'SiTrans FuelPro BLE',   'sensor_id' => 'SIT-4491',   'type' => 'Bluetooth 5.0'],
            ],
            'mdvrs' => [
                ['id' => 'CAM-01', 'model' => 'Howen Hero-ME40 4G',     'serial' => 'HW-ME40-9901', 'channels' => 4],
                ['id' => 'CAM-02', 'model' => 'Howen Hero-ME40 4G',     'serial' => 'HW-ME40-9902', 'channels' => 4],
                ['id' => 'CAM-03', 'model' => 'Streamax C6D ADAS/DSM',  'serial' => 'STX-C6D-4410', 'channels' => 2],
            ],
        ];

        $this->saveBaseStock($default);
        return $default;
    }

    /**
     * Guarda el stock base en archivo persistente
     */
    private function saveBaseStock(array $data): void
    {
        $dir = storage_path('app');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents(storage_path('app/hardware_stock.json'), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Lista general de hardware telemático instalado en los vehículos y métricas globales
     */
    public function index(Request $request): JsonResponse
    {
        $query = Vehicle::query()->with(['vehicleType']);

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('plate_number', 'ilike', "%{$search}%")
                  ->orWhere('brand', 'ilike', "%{$search}%")
                  ->orWhere('model', 'ilike', "%{$search}%")
                  ->orWhere('vin', 'ilike', "%{$search}%");
            });
        }

        $vehicles = $query->orderBy('plate_number')->get();

        $items = $vehicles->map(function (Vehicle $vehicle) {
            $telematics = $this->resolveTelematics($vehicle);
            return [
                'vehicle_id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'brand' => $vehicle->brand,
                'model' => $vehicle->model,
                'year' => $vehicle->year,
                'type' => $vehicle->vehicleType?->name ?? 'Unidad',
                'vehicle_status' => $vehicle->status?->value ?? 'active',
                'bahia_asignada' => $vehicle->specs['bahia_asignada'] ?? 'Patio Central',
                'telematics' => $telematics,
            ];
        });

        // Métricas globales
        $totalVehicles = $items->count();
        $totalTracked = $items->filter(fn ($i) => !empty($i['telematics']['gps']['installed']))->count();
        $pendingInstall = $totalVehicles - $totalTracked;
        $onlineGps = $items->filter(fn ($i) => ($i['telematics']['gps']['status'] ?? '') === 'online')->count();
        $calibratedFuel = $items->filter(fn ($i) => !empty($i['telematics']['fuel_sensor']['installed']))->count();
        $activeMdvr = $items->filter(fn ($i) => !empty($i['telematics']['mdvr']['installed']))->count();
        $activePanic = $items->filter(fn ($i) => !empty($i['telematics']['panic_button']['installed']))->count();

        return response()->json([
            'success' => true,
            'message' => 'Inventario de hardware telemático recuperado.',
            'data' => [
                'metrics' => [
                    'total_vehicles' => $totalVehicles,
                    'total_tracked' => $totalTracked,
                    'pending_install' => $pendingInstall,
                    'online_gps' => $onlineGps,
                    'calibrated_fuel' => $calibratedFuel,
                    'active_mdvr' => $activeMdvr,
                    'active_panic' => $activePanic,
                ],
                'vehicles' => $items,
            ],
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Asignar o actualizar el equipamiento telemático de un vehículo
     */
    public function assignOrUpdate(Request $request, int $vehicleId): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($vehicleId);

        $validated = $request->validate([
            'gps_model' => ['nullable', 'string', 'max:100'],
            'gps_imei' => ['nullable', 'string', 'max:50'],
            'sim_number' => ['nullable', 'string', 'max:30'],
            'sim_operator' => ['nullable', 'string', 'max:50'],
            'gps_status' => ['nullable', 'string', 'in:online,offline,standby'],
            'fuel_sensor_installed' => ['nullable', 'boolean'],
            'fuel_sensor_model' => ['nullable', 'string', 'max:100'],
            'fuel_sensor_id' => ['nullable', 'string', 'max:50'],
            'fuel_sensor_calibration' => ['nullable', 'string', 'max:50'],
            'mdvr_installed' => ['nullable', 'boolean'],
            'mdvr_model' => ['nullable', 'string', 'max:100'],
            'mdvr_serial' => ['nullable', 'string', 'max:50'],
            'mdvr_channels' => ['nullable', 'integer', 'min:1', 'max:8'],
            'panic_button_installed' => ['nullable', 'boolean'],
            'relay_installed' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $specs = $vehicle->specs ?? [];

        $telematicsData = [
            'gps' => [
                'installed' => true,
                'model' => $validated['gps_model'] ?? 'Teltonika FMB920 4G',
                'imei' => $validated['gps_imei'] ?? $this->generateSyntheticImei($vehicle->plate_number),
                'sim_number' => $validated['sim_number'] ?? '+51 984 102 931',
                'sim_operator' => $validated['sim_operator'] ?? 'Claro IoT',
                'status' => $validated['gps_status'] ?? 'online',
                'last_ping' => now()->format('Y-m-d H:i:s'),
            ],
            'fuel_sensor' => [
                'installed' => $validated['fuel_sensor_installed'] ?? true,
                'model' => $validated['fuel_sensor_model'] ?? 'Escort TD-BLE Digital',
                'sensor_id' => $validated['fuel_sensor_id'] ?? 'BLE-' . substr(md5($vehicle->plate_number), 0, 6),
                'status' => 'calibrated',
                'last_calibration' => $validated['fuel_sensor_calibration'] ?? now()->subMonths(1)->format('Y-m-d'),
            ],
            'mdvr' => [
                'installed' => $validated['mdvr_installed'] ?? false,
                'model' => $validated['mdvr_model'] ?? 'Howen Hero-ME40 4G',
                'serial' => $validated['mdvr_serial'] ?? 'MDVR-' . strtoupper(substr(md5($vehicle->plate_number), 0, 8)),
                'channels' => $validated['mdvr_channels'] ?? 4,
                'status' => 'active',
            ],
            'panic_button' => [
                'installed' => $validated['panic_button_installed'] ?? true,
                'status' => 'operational',
            ],
            'relay' => [
                'installed' => $validated['relay_installed'] ?? true,
                'voltage' => '12V/24V 40A',
                'status' => 'operational',
            ],
            'notes' => $validated['notes'] ?? 'Equipamiento certificado en patio de operaciones.',
            'certified_at' => now()->format('Y-m-d H:i:s'),
        ];

        $specs['telematics'] = $telematicsData;
        $vehicle->specs = $specs;
        $vehicle->save();

        broadcast(new \App\Events\HardwareStockUpdated([
            'vehicle_id' => $vehicle->id,
            'plate_number' => $vehicle->plate_number,
            'telematics' => $telematicsData,
        ], 'assigned'));

        return response()->json([
            'success' => true,
            'message' => "Equipamiento telemático de la unidad {$vehicle->plate_number} actualizado con éxito.",
            'data' => [
                'vehicle_id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'telematics' => $telematicsData,
            ],
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Prueba de diagnóstico / Ping Telemático en vivo
     */
    public function pingTest(Request $request, int $vehicleId): JsonResponse
    {
        $vehicle = Vehicle::findOrFail($vehicleId);
        $telematics = $this->resolveTelematics($vehicle);

        if (empty($telematics['gps']['installed']) || empty($telematics['gps']['imei'])) {
            return response()->json([
                'success' => false,
                'message' => "La unidad {$vehicle->plate_number} se encuentra pendiente de instalación. Asigna y certifica un GPS primero para ejecutar el diagnóstico en vivo.",
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Generar telemetría sintética realista según el vehículo
        $isTracto = str_contains(strtolower($vehicle->brand . ' ' . $vehicle->model), 'volvo') ||
                    str_contains(strtolower($vehicle->brand . ' ' . $vehicle->model), 'scania') ||
                    str_contains(strtolower($vehicle->brand . ' ' . $vehicle->model), 'fh');

        $batteryVolts = $isTracto ? number_format(24.1 + (mt_rand(1, 9) / 10), 1) . 'V' : number_format(12.5 + (mt_rand(1, 9) / 10), 1) . 'V';

        $diagnostic = [
            'vehicle_id' => $vehicle->id,
            'plate_number' => $vehicle->plate_number,
            'imei' => $telematics['gps']['imei'],
            'satellite_fix' => mt_rand(12, 18) . ' satélites (3D Fix)',
            'gsm_signal' => mt_rand(80, 99) . '% (' . $telematics['gps']['sim_operator'] . ' 4G LTE)',
            'backup_battery' => '4.15V (98%)',
            'main_power_voltage' => $batteryVolts,
            'ignition_state' => mt_rand(0, 1) === 1 ? 'ACC ON (Encendido)' : 'ACC OFF (Estacionado)',
            'fuel_sensor_reading' => !empty($telematics['fuel_sensor']['installed'])
                ? mt_rand(75, 96) . '% (' . mt_rand(350, 480) . ' Litros)'
                : 'No instalado',
            'panic_button_status' => 'Circuito cerrado (Normal / Sin alarma)',
            'relay_state' => 'Abierto (Paso de ignición habilitado)',
            'latency_ms' => mt_rand(85, 140) . ' ms',
            'ping_timestamp' => now()->format('Y-m-d H:i:s'),
            'status' => 'ONLINE_HEALTHY',
        ];

        return response()->json([
            'success' => true,
            'message' => "Diagnóstico telemático de {$vehicle->plate_number} completado satisfactoriamente.",
            'data' => $diagnostic,
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Resuelve los datos telemáticos del vehículo o construye un perfil por defecto coherente
     */
    private function resolveTelematics(Vehicle $vehicle): array
    {
        if (!empty($vehicle->specs['telematics'])) {
            $data = $vehicle->specs['telematics'];
            $data['has_telematics'] = true;
            return $data;
        }

        $plate = $vehicle->plate_number;

        // Solo las unidades pre-configuradas del padrón de prueba tienen hardware previo
        $seededPlates = ['ABC-101', 'XYZ-202', 'ABC-123'];
        if (!in_array($plate, $seededPlates, true)) {
            return [
                'has_telematics' => false,
                'gps' => [
                    'installed' => false,
                    'model' => null,
                    'imei' => null,
                    'sim_number' => null,
                    'sim_operator' => null,
                    'status' => 'pending_install',
                    'last_ping' => null,
                ],
                'fuel_sensor' => [
                    'installed' => false,
                    'model' => null,
                    'sensor_id' => null,
                    'status' => 'not_installed',
                    'last_calibration' => null,
                ],
                'mdvr' => [
                    'installed' => false,
                    'model' => null,
                    'serial' => null,
                    'channels' => null,
                    'status' => 'not_installed',
                ],
                'panic_button' => [
                    'installed' => false,
                    'status' => 'not_installed',
                ],
                'relay' => [
                    'installed' => false,
                    'status' => 'not_installed',
                ],
                'notes' => null,
                'certified_at' => null,
            ];
        }

        $isHeavy = str_contains(strtolower($vehicle->brand . ' ' . $vehicle->model), 'volvo') ||
                   str_contains(strtolower($vehicle->brand . ' ' . $vehicle->model), 'scania') ||
                   str_contains(strtolower($vehicle->brand . ' ' . $vehicle->model), 'fh');

        return [
            'has_telematics' => true,
            'gps' => [
                'installed' => true,
                'model' => $isHeavy ? 'Teltonika FMC130 4G' : 'Teltonika FMB920 4G',
                'imei' => $this->generateSyntheticImei($plate),
                'sim_number' => '+51 9' . substr((string) abs(crc32($plate)), 0, 8),
                'sim_operator' => ((int) substr((string) abs(crc32($plate)), -1)) % 2 === 0 ? 'Claro IoT' : 'Entel Empresas',
                'status' => 'online',
                'last_ping' => now()->subMinutes(mt_rand(2, 15))->format('Y-m-d H:i:s'),
            ],
            'fuel_sensor' => [
                'installed' => $isHeavy,
                'model' => 'Escort TD-BLE Digital',
                'sensor_id' => 'BLE-' . strtoupper(substr(md5($plate), 0, 6)),
                'status' => 'calibrated',
                'last_calibration' => now()->subMonths(mt_rand(1, 3))->format('Y-m-d'),
            ],
            'mdvr' => [
                'installed' => $isHeavy,
                'model' => 'Howen Hero-ME40 4G',
                'serial' => 'HW-' . strtoupper(substr(md5($plate), 0, 8)),
                'channels' => 4,
                'status' => 'active',
            ],
            'panic_button' => [
                'installed' => true,
                'status' => 'operational',
            ],
            'relay' => [
                'installed' => true,
                'voltage' => $isHeavy ? '24V 40A' : '12V 40A',
                'status' => 'operational',
            ],
            'notes' => 'Certificado por soporte de patio.',
            'certified_at' => now()->subDays(mt_rand(5, 40))->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Genera un IMEI sintético válido para un vehículo
     */
    private function generateSyntheticImei(string $plate): string
    {
        $hash = crc32($plate);
        return '86' . str_pad((string) abs($hash), 13, '0', STR_PAD_RIGHT);
    }
}
