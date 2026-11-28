<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The party creation of the admin, which may link the party to its Notion
 * page right away. The API keeps StorePartyRequest, without that field.
 */
class StoreAdminPartyRequest extends StorePartyRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'notion_page_id' => ['nullable', 'string', 'max:64'],
        ];
    }
}
