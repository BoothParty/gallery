<?php

namespace App\Http\Requests;

use App\Enums\FrameOrientation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFrameLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'client_name' => ['required', 'string', 'max:255'],
            'client_email' => ['required', 'email', 'max:255'],
            'orientation' => ['required', Rule::enum(FrameOrientation::class)],
            'notion_page_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'client_name.required' => "Please provide the client's name.",
            'client_email.required' => "Please provide the client's email.",
            'client_email.email' => 'The email address is not valid.',
            'orientation.required' => 'Please pick the orientation of the booth.',
        ];
    }
}
