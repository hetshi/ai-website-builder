<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateWebsiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Auth handled by middleware
    }

    public function rules(): array
    {
        return [
            'business_name' => [
                'required',
                'string',
                'min:2',
                'max:100',
            ],
            'business_type' => [
                'required',
                'string',
                'min:2',
                'max:100',
            ],
            'description' => [
                'required',
                'string',
                'min:20',
                'max:1000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'business_name.required' => 'Business name is required.',
            'business_name.min'      => 'Business name must be at least 2 characters.',
            'business_name.max'      => 'Business name must not exceed 100 characters.',
            'business_type.required' => 'Business type is required (e.g. Restaurant, Law Firm, SaaS).',
            'business_type.min'      => 'Business type must be at least 2 characters.',
            'description.required'   => 'A business description is required.',
            'description.min'        => 'Description must be at least 20 characters for best AI results.',
            'description.max'        => 'Description must not exceed 1000 characters.',
        ];
    }
}
