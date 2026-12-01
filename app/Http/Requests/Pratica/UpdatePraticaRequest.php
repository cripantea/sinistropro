<?php

namespace App\Http\Requests\Pratica;

use App\Support\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePraticaRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Il TenantScope garantisce già che la pratica appartenga al tenant.
        return auth()->check();
    }

    /** Il modulo manda i campi Numero come numeri e i Sì/No come booleani: si salvano in un solo modo. */
    protected function prepareForValidation(): void
    {
        $campi = $this->input('custom_fields');
        if (! is_array($campi)) {
            return;
        }
        foreach (auth()->user()->tenant?->getCustomFieldsSchema() ?? [] as $field) {
            $nome = $field['name'];
            if (! array_key_exists($nome, $campi)) {
                continue;
            }
            $tipo = $field['type'] ?? null;
            if ($tipo === 'boolean') {
                $campi[$nome] = filter_var($campi[$nome], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $campi[$nome];
            } elseif (is_int($campi[$nome]) || is_float($campi[$nome])) {
                $campi[$nome] = (string) $campi[$nome];
            } elseif ($tipo === 'number' && is_string($campi[$nome])) {
                $campi[$nome] = str_replace(',', '.', trim($campi[$nome]));
            }
        }
        $this->merge(['custom_fields' => $campi]);
    }

    public function rules(): array
    {
        $tenantId = TenantContext::id();

        $rules = [
            'current_status_id' => [
                'nullable',
                'exists:tenant_statuses,id',
                function ($attr, $value, $fail) use ($tenantId) {
                    if ($value && ! \App\Models\TenantStatus::where('id', $value)->where('tenant_id', $tenantId)->exists()) {
                        $fail('Stato non valido per questo tenant.');
                    }
                },
            ],
            'custom_fields' => ['nullable', 'array'],
            'compagnia'     => ['nullable', 'string', 'max:255'],
        ];

        foreach (auth()->user()->tenant?->getCustomFieldsSchema() ?? [] as $field) {
            $fieldRules = [
                ($field['required'] ?? false) ? 'required' : 'nullable',
                ...match ($field['type'] ?? null) {
                    'boolean' => ['boolean'],
                    'number' => ['string', 'numeric'], // qui max sarebbe il valore massimo, non la lunghezza,
                    default => ['string', 'max:1000'],
                },
            ];

            if (($field['type'] ?? null) === 'select') {
                $fieldRules[] = Rule::in($field['options'] ?? []);
            }

            $rules['custom_fields.' . $field['name']] = $fieldRules;
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = [];

        foreach (auth()->user()->tenant?->getCustomFieldsSchema() ?? [] as $field) {
            if ($field['required'] ?? false) {
                $messages['custom_fields.' . $field['name'] . '.required'] = "Il campo \"{$field['label']}\" è obbligatorio.";
            }
            if (($field['type'] ?? null) === 'number') {
                $messages['custom_fields.' . $field['name'] . '.numeric'] = "Il campo \"{$field['label']}\" deve essere un numero.";
            }
            if (($field['type'] ?? null) === 'select') {
                $messages['custom_fields.' . $field['name'] . '.in'] = "Il campo \"{$field['label']}\" deve essere uno dei valori consentiti.";
            }
        }

        return $messages;
    }
}
