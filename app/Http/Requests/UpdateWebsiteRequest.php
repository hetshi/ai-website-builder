<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWebsiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'website_title' => ['sometimes', 'string', 'min:2', 'max:200'],
            'tagline'       => ['sometimes', 'string', 'min:2', 'max:200'],
            'about_section' => ['sometimes', 'string', 'min:20', 'max:3000'],
            'services_list' => ['sometimes', 'array', 'min:1', 'max:20'],
            'services_list.*.name'        => ['required_with:services_list', 'string', 'max:100'],
            'services_list.*.description' => ['required_with:services_list', 'string', 'max:500'],
            'status'        => ['sometimes', 'string', 'in:active,archived'],
        ];
    }

    public function messages(): array
    {
        return [
            'services_list.array'                  => 'Services must be a list.',
            'services_list.*.name.required_with'   => 'Each service must have a name.',
            'services_list.*.description.required_with' => 'Each service must have a description.',
            'status.in'                            => 'Status must be either active or archived.',
        ];
    }
}
