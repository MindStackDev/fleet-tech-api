<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shifts;

use App\Http\Controllers\Controller;
use App\Mail\ShiftSummaryMail;
use App\Models\Defect;
use App\Models\Inspection;
use App\Models\ShiftReport;
use App\Models\ToolHandover;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Response;

final class ShiftReportController extends Controller
{
    /**
     * Previsualiza el resumen consolidado del turno actual del operador autenticado.
     */
    public function preview(Request $request): JsonResponse
    {
        $user = $request->user();
        $date = $request->filled('date')
            ? Carbon::parse((string) $request->query('date'))->toDateString()
            : Carbon::today()->toDateString();

        $summary = $this->buildShiftSummary($user->id, $date);

        $receivers = User::query()
            ->where('id', '!=', $user->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

        return response()->json([
            'success' => true,
            'message' => 'Resumen previo del turno recuperado.',
            'data' => [
                'date' => $date,
                'operator' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'summary' => $summary,
                'available_receivers' => $receivers,
            ],
        ], Response::HTTP_OK);
    }

    /**
     * Cierra el turno actual, guarda el reporte consolidado y envía el correo de confirmación.
     */
    public function close(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'shift' => ['required', 'string', 'in:morning,afternoon,night'],
            'incoming_operator_id' => ['nullable', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'recipient_email' => ['nullable', 'email', 'max:255'],
            'send_email' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $date = Carbon::today()->toDateString();
        $summary = $this->buildShiftSummary($user->id, $date);

        $incomingOperator = isset($validated['incoming_operator_id'])
            ? User::find($validated['incoming_operator_id'])
            : null;

        $recipientEmail = $validated['recipient_email']
            ?? $incomingOperator?->email
            ?? $user->email;

        $report = ShiftReport::create([
            'company_id' => $user->company_id,
            'operator_id' => $user->id,
            'incoming_operator_id' => $incomingOperator?->id,
            'shift' => $validated['shift'],
            'date' => $date,
            'inspections_count' => $summary['inspections_count'],
            'defects_reported_count' => $summary['defects_reported_count'],
            'defects_resolved_count' => $summary['defects_resolved_count'],
            'tool_handover_id' => $summary['tool_handover']['id'] ?? null,
            'tools_total' => $summary['tool_handover']['total_tools'] ?? 0,
            'tools_missing' => $summary['tool_handover']['missing_count'] ?? 0,
            'tools_damaged' => $summary['tool_handover']['damaged_count'] ?? 0,
            'summary_payload' => $summary,
            'notes' => $validated['notes'] ?? null,
            'recipient_email' => $recipientEmail,
            'email_sent' => false,
            'closed_at' => now(),
        ]);

        $report->load(['operator', 'incomingOperator', 'toolHandover']);

        $shouldSendEmail = (bool) ($validated['send_email'] ?? true);
        if ($shouldSendEmail && !empty($recipientEmail)) {
            try {
                Mail::to($recipientEmail)->send(new ShiftSummaryMail($report));
                $report->update([
                    'email_sent' => true,
                    'email_error' => null,
                ]);
            } catch (\Throwable $e) {
                $report->update([
                    'email_sent' => false,
                    'email_error' => mb_substr($e->getMessage(), 0, 250),
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => $report->email_sent
                ? "Turno cerrado y reporte enviado a {$recipientEmail}."
                : 'Turno cerrado y reporte guardado en el historial.',
            'data' => $report->fresh(['operator', 'incomingOperator', 'toolHandover']),
        ], Response::HTTP_CREATED);
    }

    /**
     * Lista los reportes de cierre de turno (para consulta del turno entrante y supervisores).
     */
    public function index(Request $request): JsonResponse
    {
        $reports = ShiftReport::with(['operator:id,name,email', 'incomingOperator:id,name,email'])
            ->orderByDesc('closed_at')
            ->limit((int) $request->query('limit', 20))
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Historial de cierres de turno recuperado.',
            'data' => $reports,
        ], Response::HTTP_OK);
    }

    /**
     * Devuelve el último cierre de turno registrado para informar al turno entrante.
     */
    public function latest(): JsonResponse
    {
        $report = ShiftReport::with(['operator:id,name,email', 'incomingOperator:id,name,email'])
            ->orderByDesc('closed_at')
            ->first();

        return response()->json([
            'success' => true,
            'message' => $report ? 'Último reporte de turno recuperado.' : 'Aún no hay cierres de turno registrados.',
            'data' => $report,
        ], Response::HTTP_OK);
    }

    /**
     * Consolida inspecciones, defectos y relevo de herramientas del operador en una fecha.
     *
     * @return array<string, mixed>
     */
    private function buildShiftSummary(int $userId, string $date): array
    {
        $startOfDay = Carbon::parse($date)->startOfDay();
        $endOfDay = Carbon::parse($date)->endOfDay();

        $inspections = Inspection::with(['vehicle:id,plate_number,brand,model'])
            ->where('operator_id', $userId)
            ->where(function ($query) use ($startOfDay, $endOfDay) {
                $query->whereBetween('inspected_at', [$startOfDay, $endOfDay])
                    ->orWhere(function ($q) use ($startOfDay, $endOfDay) {
                        $q->whereNull('inspected_at')
                            ->whereBetween('created_at', [$startOfDay, $endOfDay]);
                    });
            })
            ->orderByDesc('created_at')
            ->get();

        $reportedDefects = Defect::with(['vehicle:id,plate_number', 'item:id,label'])
            ->where('reported_by', $userId)
            ->whereBetween('created_at', [$startOfDay, $endOfDay])
            ->get();

        $resolvedDefects = Defect::with(['vehicle:id,plate_number'])
            ->where('resolved_by', $userId)
            ->whereNotNull('resolved_at')
            ->whereBetween('resolved_at', [$startOfDay, $endOfDay])
            ->get();

        $latestHandover = ToolHandover::with(['receiver:id,name,email', 'items.tool:id,code,name'])
            ->where('technician_id', $userId)
            ->whereDate('date', $date)
            ->orderByDesc('id')
            ->first();

        return [
            'inspections_count' => $inspections->count(),
            'defects_reported_count' => $reportedDefects->count(),
            'defects_resolved_count' => $resolvedDefects->count(),
            'inspections' => $inspections->map(fn (Inspection $insp) => [
                'id' => $insp->id,
                'plate_number' => $insp->vehicle?->plate_number ?? 'N/A',
                'vehicle_name' => trim(($insp->vehicle?->brand ?? '') . ' ' . ($insp->vehicle?->model ?? '')),
                'status' => $insp->status?->value ?? 'completed',
                'shift' => $insp->shift?->value ?? 'morning',
                'time' => ($insp->inspected_at ?? $insp->created_at)?->format('H:i') ?? '--:--',
            ])->values()->all(),
            'defects_reported' => $reportedDefects->map(fn (Defect $defect) => [
                'id' => $defect->id,
                'plate_number' => $defect->vehicle?->plate_number ?? 'N/A',
                'item' => $defect->item?->label ?? 'Falla',
                'description' => $defect->description,
                'severity' => $defect->severity?->value ?? 'medium',
            ])->values()->all(),
            'tool_handover' => $latestHandover ? [
                'id' => $latestHandover->id,
                'receiver_id' => $latestHandover->receiver_id,
                'receiver_name' => $latestHandover->receiver?->name ?? 'Relevo de patio',
                'status' => $latestHandover->status,
                'total_tools' => $latestHandover->total_tools,
                'missing_count' => $latestHandover->missing_count,
                'damaged_count' => $latestHandover->damaged_count,
                'notes' => $latestHandover->notes,
            ] : null,
        ];
    }
}
