<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Tools;

use App\Events\ToolHandoverCreated;
use App\Http\Controllers\Controller;
use App\Models\Tool;
use App\Models\ToolAssignment;
use App\Models\ToolHandover;
use App\Models\ToolHandoverItem;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

final class ToolController extends Controller
{
    /**
     * Catálogo e inventario de herramientas para el panel administrativo web
     */
    public function index(Request $request): JsonResponse
    {
        $query = Tool::query()->with(['activeAssignment.user', 'company']);

        if ($request->filled('category')) {
            $query->where('category', $request->query('category'));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('code', 'ilike', "%{$search}%")
                  ->orWhere('name', 'ilike', "%{$search}%")
                  ->orWhere('brand_model', 'ilike', "%{$search}%")
                  ->orWhere('serial_number', 'ilike', "%{$search}%");
            });
        }

        $allTools = Tool::all();
        $tools = $query->orderBy('code')->paginate((int) $request->query('per_page', 20));

        $metrics = [
            'total' => $allTools->count(),
            'assigned' => $allTools->where('status', 'assigned')->count(),
            'available' => $allTools->where('status', 'available')->count(),
            'maintenance' => $allTools->where('status', 'maintenance')->count(),
            'lost' => $allTools->where('status', 'lost')->count(),
        ];

        return response()->json([
            'success' => true,
            'message' => 'Inventario de herramientas de soporte recuperado.',
            'metrics' => $metrics,
            'data' => $tools->items(),
            'meta' => [
                'current_page' => $tools->currentPage(),
                'last_page' => $tools->lastPage(),
                'total' => $tools->total(),
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Crear una nueva herramienta de dotación
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:50', 'unique:tools,code'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'in:Diagnóstico,Eléctrica,Mecánica,Seguridad,General'],
            'brand_model' => ['nullable', 'string', 'max:100'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $tool = Tool::create([
            'company_id' => $request->user()->company_id,
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'category' => $validated['category'],
            'brand_model' => $validated['brand_model'] ?? null,
            'serial_number' => $validated['serial_number'] ?? null,
            'status' => 'available',
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'message' => "Herramienta {$tool->code} registrada con éxito en bodega.",
            'data' => $tool,
        ], Response::HTTP_CREATED);
    }

    /**
     * Asignar herramienta a un colaborador técnico
     */
    public function assign(Request $request, int $toolId): JsonResponse
    {
        $tool = Tool::findOrFail($toolId);

        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::findOrFail($validated['user_id']);

        DB::transaction(function () use ($tool, $user, $validated) {
            // Cerrar asignación anterior activa si existiese
            ToolAssignment::where('tool_id', $tool->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'returned',
                    'returned_at' => now(),
                ]);

            ToolAssignment::create([
                'tool_id' => $tool->id,
                'user_id' => $user->id,
                'assigned_at' => now(),
                'status' => 'active',
                'notes' => $validated['notes'] ?? 'Asignación de dotación técnica.',
            ]);

            $tool->update(['status' => 'assigned']);
        });

        return response()->json([
            'success' => true,
            'message' => "Herramienta {$tool->name} asignada exitosamente a {$user->name}.",
            'data' => $tool->load('activeAssignment.user'),
        ], Response::HTTP_OK);
    }

    /**
     * Herramientas asignadas actualmente al usuario técnico autenticado (App Móvil)
     */
    public function myKit(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $assignments = ToolAssignment::where('user_id', $userId)
            ->where('status', 'active')
            ->with('tool')
            ->get();

        $tools = $assignments->pluck('tool')->filter()->values();

        // Si el técnico no tiene herramientas asignadas aún en DB, proveer el kit estándar asignado
        if ($tools->isEmpty()) {
            $tools = Tool::where('status', 'assigned')->limit(8)->get();
        }

        return response()->json([
            'success' => true,
            'message' => 'Kit de herramientas de guardia recuperado.',
            'data' => $tools,
        ], Response::HTTP_OK);
    }

    /**
     * Registrar Checklist y Acta de Relevo de Herramientas de Turno (App Móvil)
     */
    public function shiftHandover(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shift' => ['required', 'string', 'in:morning,afternoon,night'],
            'receiver_id' => ['nullable', 'exists:users,id'],
            'technician_signature_path' => ['required', 'string'],
            'receiver_signature_path' => ['nullable', 'string'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.tool_id' => ['required', 'exists:tools,id'],
            'items.*.condition' => ['required', 'string', 'in:operational,damaged,missing'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $technician = $request->user();
        $items = $validated['items'];

        $missingCount = 0;
        $damagedCount = 0;

        foreach ($items as $item) {
            if ($item['condition'] === 'missing') {
                $missingCount++;
            } elseif ($item['condition'] === 'damaged') {
                $damagedCount++;
            }
        }

        $handoverStatus = ($missingCount === 0 && $damagedCount === 0) ? 'conforme' : 'observado';

        $handover = DB::transaction(function () use ($technician, $validated, $items, $missingCount, $damagedCount, $handoverStatus) {
            $record = ToolHandover::create([
                'company_id' => $technician->company_id,
                'technician_id' => $technician->id,
                'receiver_id' => $validated['receiver_id'] ?? null,
                'shift' => $validated['shift'],
                'date' => now()->toDateString(),
                'total_tools' => count($items),
                'missing_count' => $missingCount,
                'damaged_count' => $damagedCount,
                'technician_signature_path' => $validated['technician_signature_path'],
                'receiver_signature_path' => $validated['receiver_signature_path'] ?? null,
                'notes' => $validated['notes'] ?? 'Relevo de guardia de herramientas completado en patio.',
                'status' => $handoverStatus,
            ]);

            foreach ($items as $item) {
                ToolHandoverItem::create([
                    'tool_handover_id' => $record->id,
                    'tool_id' => $item['tool_id'],
                    'condition' => $item['condition'],
                    'notes' => $item['notes'] ?? null,
                ]);

                // Actualizar estado de la herramienta si está dañada o perdida
                if ($item['condition'] === 'missing') {
                    Tool::where('id', $item['tool_id'])->update(['status' => 'lost']);
                } elseif ($item['condition'] === 'damaged') {
                    Tool::where('id', $item['tool_id'])->update(['status' => 'maintenance']);
                }
            }

            return $record;
        });

        $loadedHandover = $handover->load(['technician', 'receiver', 'items.tool']);

        // Disparar evento WebSocket en tiempo real para el panel web
        try {
            broadcast(new ToolHandoverCreated($loadedHandover));
        } catch (\Throwable $e) {
            // Ignorar en caso de error de socket sin interrumpir la respuesta
        }

        return response()->json([
            'success' => true,
            'message' => 'Acta de relevo de herramientas registrada y certificada exitosamente.',
            'data' => $loadedHandover,
        ], Response::HTTP_CREATED);
    }

    /**
     * Historial de actas de relevo para la web
     */
    public function handovers(Request $request): JsonResponse
    {
        $handovers = ToolHandover::with(['technician', 'receiver', 'items.tool'])
            ->orderByDesc('created_at')
            ->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'message' => 'Historial de actas de relevo de herramientas recuperado.',
            'data' => $handovers->items(),
            'meta' => [
                'current_page' => $handovers->currentPage(),
                'last_page' => $handovers->lastPage(),
                'total' => $handovers->total(),
            ],
        ], Response::HTTP_OK);
    }
}
