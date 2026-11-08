<?php

namespace App\Http\Requests;

use App\Enums\ClientGoal;
use App\Enums\ClientStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ownership is checked by the controller's policy calls
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => Str::lower(trim((string) $this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $client = $this->route('client');

        return [
            'name' => ['required', 'string', 'max:120'],
            // A coach cannot have two clients with the same email; different coaches can.
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('clients', 'email')
                    ->where('coach_id', $this->user()->id)
                    ->ignore($client?->id),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'goal' => ['required', Rule::enum(ClientGoal::class)],
            'start_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::enum(ClientStatus::class)],
            'notes' => ['nullable', 'string', 'max:10000'],
            'timezone' => ['nullable', 'timezone:all_with_bc'],
            'check_in_day' => ['nullable', 'integer', 'between:0,6'],
        ];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'You already have a client with this email.',
        ];
    }
}
