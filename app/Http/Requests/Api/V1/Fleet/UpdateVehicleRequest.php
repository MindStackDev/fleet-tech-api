<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Fleet;

use App\Enums\VehicleStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class UpdateVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $vehicleId = $this->route('id') ?? $this->route('vehicle');

        return [
            'vehicle_type_id' => ['sometimes', 'required', 'exists:vehicle_types,id'],
            'plate_number' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('vehicles', 'plate_number')->ignore($vehicleId)->withoutTrashed(),
            ],
            'vin' => ['nullable', 'string', 'max:50'],
            'brand' => ['sometimes', 'required', 'string', 'max:100'],
            'model' => ['sometimes', 'required', 'string', 'max:100'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:' . ((int) date('Y') + 1)],
            'current_mileage' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', new Enum(VehicleStatus::class)],
            'specs' => ['nullable', 'array'],
        ];
    }
}
