<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class DniLookupController extends Controller
{
    public function lookup(Request $request, string $dni): JsonResponse
    {
        $cleanDni = trim($dni);

        if (!preg_match('/^\d{8}$/', $cleanDni)) {
            return response()->json([
                'success' => false,
                'message' => 'El DNI debe contener exactamente 8 dígitos numéricos.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $token = config('services.reniec.token');
        $data = null;

        // 1. Intentar con v2 si se configuró un token
        if (!empty($token)) {
            try {
                $v2Url = config('services.reniec.base_url', 'https://api.apis.net.pe/v2/reniec/dni');
                $response = Http::timeout(5)
                    ->withToken($token)
                    ->acceptJson()
                    ->get($v2Url, [
                        'numero' => $cleanDni,
                    ]);

                if ($response->successful()) {
                    $data = $response->json();
                }
            } catch (\Throwable $e) {
                Log::warning("Fallo en consulta DNI v2 con token: " . $e->getMessage());
            }
        }

        // 2. Si no hay token o falló v2, consultar endpoint público v1 (sin necesidad de token)
        if (!$data) {
            try {
                $v1Response = Http::timeout(6)
                    ->withHeaders([
                        'Referer' => 'https://apis.net.pe',
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                        'Accept' => 'application/json',
                    ])
                    ->get('https://api.apis.net.pe/v1/dni', [
                        'numero' => $cleanDni,
                    ]);

                if ($v1Response->successful()) {
                    $data = $v1Response->json();
                } elseif ($v1Response->status() === 404) {
                    return response()->json([
                        'success' => false,
                        'message' => 'No se encontró registro para el DNI ' . $cleanDni . ' en el padrón.',
                    ], Response::HTTP_OK);
                }
            } catch (\Throwable $e) {
                Log::warning("Fallo en consulta DNI v1 pública: " . $e->getMessage());
            }
        }

        // 3. Procesar datos si se obtuvieron
        if ($data && (isset($data['nombres']) || isset($data['nombre']))) {
            $nombres = $data['nombres'] ?? '';
            $apellidoPaterno = $data['apellidoPaterno'] ?? ($data['apellido_paterno'] ?? '');
            $apellidoMaterno = $data['apellidoMaterno'] ?? ($data['apellido_materno'] ?? '');

            if (empty($nombres) && !empty($data['nombre'])) {
                $fullName = trim($data['nombre']);
            } else {
                $fullName = trim("{$nombres} {$apellidoPaterno} {$apellidoMaterno}");
            }

            $formattedName = mb_convert_case($fullName, MB_CASE_TITLE, 'UTF-8');
            $firstName = mb_convert_case($nombres ?: explode(' ', $fullName)[0], MB_CASE_TITLE, 'UTF-8');
            $lastName = mb_convert_case(trim("{$apellidoPaterno} {$apellidoMaterno}"), MB_CASE_TITLE, 'UTF-8');

            return response()->json([
                'success' => true,
                'message' => 'Datos obtenidos satisfactoriamente de RENIEC.',
                'data' => [
                    'dni' => $cleanDni,
                    'name' => $formattedName,
                    'first_name' => $firstName,
                    'last_name' => $lastName,
                    'raw' => $data,
                ],
            ], Response::HTTP_OK);
        }

        return response()->json([
            'success' => false,
            'message' => 'No se pudo consultar automáticamente el DNI en este momento. Puedes ingresar los datos manualmente.',
        ], Response::HTTP_OK);
    }
}
