<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Tool;
use App\Models\ToolAssignment;
use App\Models\User;
use Illuminate\Database\Seeder;

final class ToolSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::first();
        $technician = User::where('role', UserRole::TECHNICIAN)->first()
            ?? User::where('email', 'mecanico@fleettech.pe')->first();

        $tools = [
            [
                'code' => 'HER-001',
                'name' => 'Multímetro Digital Automotriz True-RMS',
                'category' => 'Eléctrica',
                'brand_model' => 'Fluke 87V Industrial',
                'serial_number' => 'FLK-992014',
                'assigned' => true,
            ],
            [
                'code' => 'HER-002',
                'name' => 'Escáner de Diagnóstico OBD2 / J1939 Heavy Duty',
                'category' => 'Diagnóstico',
                'brand_model' => 'Launch X431 HD III',
                'serial_number' => 'LCH-883921',
                'assigned' => true,
            ],
            [
                'code' => 'HER-003',
                'name' => 'Cautín a Gas Butano para Empalmes en Patio',
                'category' => 'Eléctrica',
                'brand_model' => 'Portasol Pro-Piezo 75W',
                'serial_number' => 'PTS-110293',
                'assigned' => true,
            ],
            [
                'code' => 'HER-004',
                'name' => 'Alicate Crimpador de Terminales Automotrices',
                'category' => 'Mecánica',
                'brand_model' => 'Knipex PreciForce 97 52 36',
                'serial_number' => 'KNP-442109',
                'assigned' => true,
            ],
            [
                'code' => 'HER-005',
                'name' => 'Probador de Polaridad y Tensión 12V/24V con Pantalla',
                'category' => 'Diagnóstico',
                'brand_model' => 'Power Probe III Circuit Tester',
                'serial_number' => 'PP3-662819',
                'assigned' => true,
            ],
            [
                'code' => 'HER-006',
                'name' => 'Juego de Llaves Mixtas y Dados Torx para Tableros',
                'category' => 'Mecánica',
                'brand_model' => 'Stanley FatMax 42 Piezas',
                'serial_number' => 'STN-551029',
                'assigned' => true,
            ],
            [
                'code' => 'HER-007',
                'name' => 'Linterna Frontal LED Recargable de Alta Intensidad',
                'category' => 'Seguridad',
                'brand_model' => 'Ledlenser H8R 600 Lumens',
                'serial_number' => 'LLN-330192',
                'assigned' => true,
            ],
            [
                'code' => 'HER-008',
                'name' => 'Taladro Atornillador Inalámbrico Brushless 18V',
                'category' => 'Mecánica',
                'brand_model' => 'DeWalt DCD791D2 con maletín',
                'serial_number' => 'DWT-772810',
                'assigned' => true,
            ],
            [
                'code' => 'HER-009',
                'name' => 'Pistola de Calor Portátil para Termocontraíble',
                'category' => 'Eléctrica',
                'brand_model' => 'Bosch GHG 20-63 Professional',
                'serial_number' => 'BSH-110943',
                'assigned' => false,
            ],
            [
                'code' => 'HER-010',
                'name' => 'Pinza Amperimétrica AC/DC para Consumo Parásito',
                'category' => 'Diagnóstico',
                'brand_model' => 'Uni-T UT210E Mini True-RMS',
                'serial_number' => 'UNT-440291',
                'assigned' => false,
            ],
        ];

        foreach ($tools as $t) {
            $isAssigned = $t['assigned'] && $technician;
            $tool = Tool::create([
                'company_id' => $company?->id,
                'code' => $t['code'],
                'name' => $t['name'],
                'category' => $t['category'],
                'brand_model' => $t['brand_model'],
                'serial_number' => $t['serial_number'],
                'status' => $isAssigned ? 'assigned' : 'available',
                'notes' => 'Herramienta de dotación certificada para personal de patio.',
            ]);

            if ($isAssigned) {
                ToolAssignment::create([
                    'tool_id' => $tool->id,
                    'user_id' => $technician->id,
                    'assigned_at' => now()->subDays(5),
                    'status' => 'active',
                    'notes' => 'Asignado como kit de herramientas de guardia técnica.',
                ]);
            }
        }
    }
}
