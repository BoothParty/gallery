<?php

namespace App\Models;

use App\Services\Notion\NotionPage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class NotionLink extends Model
{
    /** @var list<string> */
    protected $fillable = ['page_id', 'title', 'url'];

    /**
     * @return MorphTo<Model, $this>
     */
    public function notionable(): MorphTo
    {
        return $this->morphTo();
    }

    public function toNotionPage(): NotionPage
    {
        return new NotionPage($this->page_id, $this->title, $this->url);
    }
}
