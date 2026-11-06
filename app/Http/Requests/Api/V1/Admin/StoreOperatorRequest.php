<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Admin;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

final class StoreOperatorRequest extends FormRequest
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
        return [
            'name' => [
                'required',
                'string',
                'min:3',
                'max:100',
                'regex:/^[\pL\s]+$/u',
            ],
            'dni' => [
                'required',
                'string',
                'min:8',
                'max:20',
                Rule::unique('users', 'dni'),
            ],
            'email' => [
                'required',
                'string',
                'email:filter',
                'max:100',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'string',
                'min:6',
                'max:50',
                'confirmed',
            ],
            'password_confirmation' => [
                'required_with:password',
                'string',
            ],
            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],
            'shift' => [
                'nullable',
                'string',
                'in:morning,afternoon,night,any',
            ],
            'role' => [
                'nullable',
                new Enum(UserRole::class),
            ],
            'emergency_contact' => [
                'nullable',
                'string',
                'max:100',
            ],
            'notes' => [
                'nullable',
                'string',
                'max:500',
            ],
            'is_active' => [
                'nullable',
                'boolean',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre completo del personal es obligatorio.',
            'name.min' => 'El nombre debe tener al menos 3 caracteres.',
            'name.max' => 'El nombre no puede superar los 100 caracteres.',
            'name.regex' => 'El nombre solo puede contener letras y espacios.',

            'dni.required' => 'El documento de identidad (DNI) es obligatorio.',
            'dni.min' => 'El DNI debe tener al menos 8 dígitos.',
            'dni.unique' => 'Este número de documento ya se encuentra registrado.',

            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Debes ingresar un correo electrónico válido.',
            'email.unique' => 'Este correo ya se encuentra registrado por otro usuario.',

            'password.required' => 'La contraseña de acceso es obligatoria.',
            'password.min' => 'La contraseña debe contener al menos 6 caracteres.',
            'password.confirmed' => 'La confirmación de la contraseña no coincide.',
            'password_confirmation.required_with' => 'Debes confirmar la contraseña.',

            'shift.in' => 'El turno seleccionado no es válido.',
        ];
    }
}
