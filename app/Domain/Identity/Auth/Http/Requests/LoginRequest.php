<?php

declare(strict_types=1);

namespace App\Domain\Identity\Auth\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an API login (B.1#12 — Form Request validation on every write path).
 */
final class LoginRequest extends FormRequest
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
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ];
    }
}
