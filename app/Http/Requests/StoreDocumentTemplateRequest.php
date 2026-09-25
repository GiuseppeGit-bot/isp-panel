<?php

namespace App\Http\Requests;

use App\Models\DocumentTemplate;
use App\Services\Documents\PlaceholderRenderer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreDocumentTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var DocumentTemplate|null $template */
        $template = $this->route('template');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'alpha_dash', Rule::unique('document_templates', 'slug')->ignore($template?->id)],
            'contract_type' => ['required', 'string', 'max:40'],
            'body' => ['required', 'string', 'max:200000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('body')) {
                return;
            }

            $unknown = app(PlaceholderRenderer::class)->unknownTags((string) $this->input('body'));
            if ($unknown !== []) {
                $validator->errors()->add('body', 'Placeholder sconosciuti: '.implode(', ', $unknown));
            }
        }];
    }
}
