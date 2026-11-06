<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\StoreOperatorRequest;
use App\Http\Requests\Api\V1\Admin\UpdateOperatorRequest;
use App\Http\Resources\Api\V1\Auth\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

final class AdminOperatorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = User::query()
            ->with('company');

        if ($request->filled('role')) {
            $query->where('role', $request->query('role'));
        } else {
            // Mostrar personal operativo de patio (inspectores, técnicos, supervisores)
            $query->whereIn('role', [UserRole::OPERATOR, UserRole::TECHNICIAN, UserRole::SUPERVISOR]);
        }

        if ($user && $user->company_id) {
            $query->where('company_id', $user->company_id);
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                  ->orWhere('email', 'ilike', "%{$search}%")
                  ->orWhere('dni', 'ilike', "%{$search}%")
                  ->orWhere('phone', 'ilike', "%{$search}%")
                  ->orWhere('notes', 'ilike', "%{$search}%");
            });
        }

        if ($request->filled('shift')) {
            $query->where('shift', $request->query('shift'));
        }

        if ($request->filled('status')) {
            $isActive = $request->query('status') === 'active';
            $query->where('is_active', $isActive);
        }

        $operators = $query->withCount(['performedInspections', 'receivedInspections'])
            ->orderBy('name')
            ->paginate((int) $request->query('per_page', 50));

        return response()->json([
            'success' => true,
            'message' => 'Lista de personal de patio recuperada exitosamente.',
            'data' => UserResource::collection($operators),
            'meta' => [
                'current_page' => $operators->currentPage(),
                'last_page' => $operators->lastPage(),
                'total' => $operators->total(),
                'per_page' => $operators->perPage(),
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    public function store(StoreOperatorRequest $request): JsonResponse
    {
        $admin = $request->user();
        $data = $request->validated();

        $role = isset($data['role'])
            ? UserRole::from((string) $data['role'])
            : UserRole::OPERATOR;

        $operator = User::create([
            'company_id' => $admin->company_id,
            'name' => $data['name'],
            'dni' => $data['dni'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'phone' => $data['phone'] ?? null,
            'shift' => $data['shift'] ?? 'morning',
            'emergency_contact' => $data['emergency_contact'] ?? null,
            'notes' => $data['notes'] ?? null,
            'role' => $role,
            'is_active' => $request->boolean('is_active', true),
        ]);

        $operator->load('company');

        return response()->json([
            'success' => true,
            'message' => "Personal {$operator->name} registrado correctamente.",
            'data' => new UserResource($operator),
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $operator = User::with(['company', 'performedInspections.vehicle', 'receivedInspections.vehicle'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Detalle del colaborador obtenido correctamente.',
            'data' => new UserResource($operator),
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    public function update(UpdateOperatorRequest $request, int $id): JsonResponse
    {
        $operator = User::findOrFail($id);

        $data = $request->validated();
        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }
        unset($data['password_confirmation']);

        if (isset($data['role'])) {
            $data['role'] = UserRole::from((string) $data['role']);
        }

        $operator->update($data);
        $operator->load('company');

        return response()->json([
            'success' => true,
            'message' => "Datos de {$operator->name} actualizados satisfactoriamente.",
            'data' => new UserResource($operator),
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    public function toggleStatus(Request $request, int $id): JsonResponse
    {
        $operator = User::findOrFail($id);
        $operator->is_active = !$operator->is_active;
        $operator->save();

        return response()->json([
            'success' => true,
            'message' => $operator->is_active
                ? "Colaborador {$operator->name} habilitado en patio."
                : "Colaborador {$operator->name} suspendido/desactivado.",
            'data' => new UserResource($operator),
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }

    public function destroy(int $id): JsonResponse
    {
        $operator = User::findOrFail($id);
        $name = $operator->name;

        // Comprobar si tiene registros de inspecciones históricas
        $hasHistory = $operator->performedInspections()->exists() || $operator->receivedInspections()->exists();

        if ($hasHistory) {
            $operator->is_active = false;
            $operator->save();

            return response()->json([
                'success' => true,
                'message' => "Colaborador {$name} dado de baja (desactivado) para preservar el historial de auditorías.",
                'data' => null,
                'meta' => [
                    'timestamp' => now()->toIso8601String(),
                ],
            ], Response::HTTP_OK);
        }

        $operator->delete();

        return response()->json([
            'success' => true,
            'message' => "Registro de {$name} eliminado completamente del sistema.",
            'data' => null,
            'meta' => [
                'timestamp' => now()->toIso8601String(),
            ],
        ], Response::HTTP_OK);
    }
}
