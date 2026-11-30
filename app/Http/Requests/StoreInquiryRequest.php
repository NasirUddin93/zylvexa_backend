<?php

namespace App\Http\Requests;

use App\Enums\InquiryType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Mirrors the website's Zod schemas (src/lib/schemas/inquiry.ts) so data is
 * validated again on the server that stores it.
 */
class StoreInquiryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $singleLine = 'not_regex:/[\r\n]/';
        $isQuote = $this->input('type') === InquiryType::Quote->value;

        return [
            'type' => ['required', Rule::enum(InquiryType::class)],
            'name' => ['required', 'string', 'min:2', 'max:100', $singleLine],
            'email' => ['required', 'string', 'max:254', 'email:rfc', $singleLine],
            'company' => ['nullable', 'string', 'max:120', $singleLine],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[+()\-.\s\d]{6,40}$/'],
            'country' => ['nullable', 'string', 'max:80', $singleLine],
            'subject' => [Rule::requiredIf(! $isQuote), 'nullable', 'string', 'min:3', 'max:150', $singleLine],
            'message' => ['required', 'string', 'min:'.($isQuote ? 20 : 10), 'max:5000'],
            'interest' => [Rule::requiredIf($isQuote), 'nullable', 'string', 'max:80', $singleLine],
            'budget' => [Rule::requiredIf($isQuote), 'nullable', 'string', 'max:40', $singleLine],
            'timeline' => [Rule::requiredIf($isQuote), 'nullable', 'string', 'max:40', $singleLine],
            'consent' => ['accepted'],
            'meta' => ['sometimes', 'array'],
            'meta.ip' => ['nullable', 'ip'],
            'meta.user_agent' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * Trim incoming strings before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(collect($this->only([
            'name', 'email', 'company', 'phone', 'country', 'subject', 'message', 'interest', 'budget', 'timeline',
        ]))->map(fn (mixed $value): mixed => is_string($value) ? trim($value) : $value)->all());
    }
}
