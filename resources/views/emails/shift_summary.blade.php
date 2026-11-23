<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de Cierre de Turno - FleetTech</title>
</head>
<body style="font-family: Arial, Helvetica, sans-serif; background-color: #f1f5f9; margin: 0; padding: 24px; color: #0f172a;">
    @php
        $shiftLabel = match($report->shift) {
            'morning' => 'Turno Mañana',
            'afternoon' => 'Turno Tarde',
            'night' => 'Turno Noche',
            default => ucfirst($report->shift),
        };
        $payload = $report->summary_payload ?? [];
        $inspections = $payload['inspections'] ?? [];
        $handover = $payload['tool_handover'] ?? null;
    @endphp

    <div style="max-width: 640px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; border: 1px solid #cbd5e1;">
        <div style="background-color: #0f172a; color: #ffffff; padding: 20px 24px;">
            <h1 style="margin: 0; font-size: 18px; letter-spacing: 0.3px;">FleetTech • Reporte de Cierre de Turno</h1>
            <p style="margin: 6px 0 0; font-size: 13px; color: #94a3b8;">
                {{ $shiftLabel }} • {{ $report->date?->format('d/m/Y') }} • Cerrado a las {{ $report->closed_at?->format('H:i') }}
            </p>
        </div>

        <div style="padding: 24px;">
            <table style="width: 100%; border-collapse: collapse; margin-bottom: 18px; font-size: 13px;">
                <tr>
                    <td style="padding: 6px 0; color: #475569;"><strong>Operador Saliente:</strong></td>
                    <td style="padding: 6px 0;">{{ $report->operator?->name ?? 'Operador' }}</td>
                </tr>
                <tr>
                    <td style="padding: 6px 0; color: #475569;"><strong>Relevo Entrante:</strong></td>
                    <td style="padding: 6px 0;">{{ $report->incomingOperator?->name ?? 'No especificado' }}</td>
                </tr>
            </table>

            <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px;">
                <tr>
                    <td style="width: 25%; background: #eff6ff; padding: 12px; border-radius: 8px; text-align: center;">
                        <div style="font-size: 20px; font-weight: bold; color: #1d4ed8;">{{ $report->inspections_count }}</div>
                        <div style="font-size: 11px; color: #475569;">Inspecciones</div>
                    </td>
                    <td style="width: 4px;"></td>
                    <td style="width: 25%; background: #fef2f2; padding: 12px; border-radius: 8px; text-align: center;">
                        <div style="font-size: 20px; font-weight: bold; color: #b91c1c;">{{ $report->defects_reported_count }}</div>
                        <div style="font-size: 11px; color: #475569;">Defectos</div>
                    </td>
                    <td style="width: 4px;"></td>
                    <td style="width: 25%; background: #ecfdf5; padding: 12px; border-radius: 8px; text-align: center;">
                        <div style="font-size: 20px; font-weight: bold; color: #047857;">{{ $report->defects_resolved_count }}</div>
                        <div style="font-size: 11px; color: #475569;">Resueltos</div>
                    </td>
                    <td style="width: 4px;"></td>
                    <td style="width: 25%; background: #fffbeb; padding: 12px; border-radius: 8px; text-align: center;">
                        <div style="font-size: 20px; font-weight: bold; color: #b45309;">{{ $report->tools_total }}</div>
                        <div style="font-size: 11px; color: #475569;">Herramientas</div>
                    </td>
                </tr>
            </table>

            <h3 style="font-size: 14px; color: #0f172a; border-bottom: 1px solid #e2e8f0; padding-bottom: 6px; margin-bottom: 10px;">
                Vehículos Inspeccionados en el Turno
            </h3>
            @if(count($inspections) > 0)
                <table style="width: 100%; border-collapse: collapse; font-size: 12px; margin-bottom: 18px;">
                    <thead>
                        <tr style="background-color: #f8fafc; text-align: left; color: #475569;">
                            <th style="padding: 8px; border-bottom: 1px solid #e2e8f0;">Placa</th>
                            <th style="padding: 8px; border-bottom: 1px solid #e2e8f0;">Unidad</th>
                            <th style="padding: 8px; border-bottom: 1px solid #e2e8f0;">Estado</th>
                            <th style="padding: 8px; border-bottom: 1px solid #e2e8f0;">Hora</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($inspections as $insp)
                            <tr>
                                <td style="padding: 8px; border-bottom: 1px solid #f1f5f9; font-weight: bold;">{{ $insp['plate_number'] ?? '-' }}</td>
                                <td style="padding: 8px; border-bottom: 1px solid #f1f5f9;">{{ $insp['vehicle_name'] ?? '-' }}</td>
                                <td style="padding: 8px; border-bottom: 1px solid #f1f5f9;">{{ strtoupper($insp['status'] ?? 'OK') }}</td>
                                <td style="padding: 8px; border-bottom: 1px solid #f1f5f9;">{{ $insp['time'] ?? '--:--' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p style="font-size: 12px; color: #64748b; margin-bottom: 18px;">No se registraron inspecciones de vehículos en este turno.</p>
            @endif

            <h3 style="font-size: 14px; color: #0f172a; border-bottom: 1px solid #e2e8f0; padding-bottom: 6px; margin-bottom: 10px;">
                Delegación de Herramientas
            </h3>
            @if($handover)
                <p style="font-size: 12px; color: #334155; margin: 0 0 18px;">
                    Acta #{{ $handover['id'] }} • Estado: <strong>{{ strtoupper($handover['status'] ?? 'conforme') }}</strong> •
                    Entregado a: <strong>{{ $handover['receiver_name'] ?? 'Relevo de patio' }}</strong> •
                    Total: {{ $handover['total_tools'] ?? 0 }} | Dañadas: {{ $handover['damaged_count'] ?? 0 }} | Faltantes: {{ $handover['missing_count'] ?? 0 }}
                </p>
            @else
                <p style="font-size: 12px; color: #64748b; margin-bottom: 18px;">No se registró acta de relevo de herramientas en este turno.</p>
            @endif

            @if($report->notes)
                <div style="background-color: #f8fafc; border-left: 4px solid #0284c7; padding: 12px; border-radius: 4px; font-size: 12px; color: #334155;">
                    <strong>Consignas / Novedades para el siguiente turno:</strong><br>
                    {{ $report->notes }}
                </div>
            @endif
        </div>

        <div style="background-color: #f8fafc; padding: 14px 24px; font-size: 11px; color: #64748b; text-align: center; border-top: 1px solid #e2e8f0;">
            Generado automáticamente por FleetTech • Confirmación de Cierre de Turno
        </div>
    </div>
</body>
</html>
