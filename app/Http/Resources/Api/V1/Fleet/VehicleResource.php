<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1\Fleet;

use App\Http\Resources\Api\V1\Defects\DefectResource;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vehicle
 */
final class VehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latest = $this->relationLoaded('latestInspection')
            ? $this->latestInspection
            : ($this->relationLoaded('inspections') ? $this->inspections->sortByDesc('created_at')->first() : null);

        $isToday = false;
        $inspectedAt = null;
        $inspectorName = null;
        $yardLocation = null;
        $inspectionStatus = null;

        if ($latest) {
            // Se considera verificado si la inspección fue en las últimas 24 horas
            $isToday = $latest->created_at && (
                $latest->created_at->isToday() ||
                $latest->created_at->greaterThanOrEqualTo(now()->subHours(24))
            );
            $inspectedAt = $latest->created_at ? $latest->created_at->format('h:i A') : null;
            $inspectorName = $latest->operator?->name ?? 'Roberto Sánchez (Técnico Soporte)';
            $yardLocation = $latest->yard_location ?? ($this->specs['bahia_asignada'] ?? 'Patio Central');
            $inspectionStatus = $latest->status?->value ?? 'passed';
        }

        return [
            'id' => $this->id,
            'plate_number' => $this->plate_number,
            'vin' => $this->vin,
            'brand' => $this->brand,
            'model' => $this->model,
            'year' => $this->year,
            'current_mileage' => $this->current_mileage,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'specs' => $this->specs,
            'vehicle_type' => [
                'id' => $this->vehicleType?->id,
                'name' => $this->vehicleType?->name,
            ],
            'company' => [
                'id' => $this->company?->id,
                'name' => $this->company?->name,
            ],
            'inspection_today' => [
                'is_inspected' => $isToday,
                'inspected_at' => $inspectedAt,
                'inspector_name' => $inspectorName,
                'yard_location' => $yardLocation,
                'status' => $inspectionStatus,
            ],
            'open_defects_count' => $this->whenCounted('defects'),
            'open_defects' => DefectResource::collection($this->whenLoaded('defects')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
