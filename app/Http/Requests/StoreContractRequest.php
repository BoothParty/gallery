<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreContractRequest extends FormRequest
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
            'pdf' => ['required', 'file', 'mimes:pdf', 'max:20480'],
            // The API may send the contract right away; the admin names the client after the review.
            'signer_name' => ['nullable', 'required_with:signer_email', 'string', 'max:255'],
            'signer_email' => ['nullable', 'required_with:signer_name', 'email', 'max:255'],
            // The rental's row in the Notion « Locations » database, its id dashed or not.
            'notion_page_id' => ['nullable', 'string', 'max:64'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pdf.required' => 'Please provide the contract PDF.',
            'pdf.mimes' => 'The contract must be a PDF.',
            'pdf.max' => 'The contract must not exceed 20 MB.',
            'signer_name.required_with' => "Please provide the client's name along with their email.",
            'signer_email.required_with' => "Please provide the client's email along with their name.",
            'signer_email.email' => 'The email address is not valid.',
        ];
    }
}
