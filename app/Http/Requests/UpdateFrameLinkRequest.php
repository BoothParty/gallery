<?php

namespace App\Http\Requests;

/**
 * The same fields as a new link, its Notion page aside: that one changes
 * through the Notion dialog, as on the other admin lists.
 */
class UpdateFrameLinkRequest extends StoreFrameLinkRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return collect(parent::rules())->except('notion_page_id')->all();
    }
}
