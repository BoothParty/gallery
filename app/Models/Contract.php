<?php

namespace App\Models;

use App\Enums\ContractStatus;
use App\Models\Concerns\HasNotionPage;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A rental contract put up for signature. The PDF itself lives in Documenso;
 * this only keeps what it takes to follow the envelope and embed the client's
 * signing page.
 */
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasFactory, HasNotionPage, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'title',
        'status',
        'documenso_envelope_id',
        'documenso_recipient_id',
        'signer_name',
        'signer_email',
        'signing_token',
        'rental',
        'sent_at',
        'signed_at',
    ];

    /**
     * Mirrors the column default, which a freshly created model would not
     * see otherwise.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ContractStatus::Draft->value,
    ];

    /**
     * The signing token opens the client's signature on its own, so it stays
     * out of serialized output.
     *
     * @var list<string>
     */
    protected $hidden = [
        'signing_token',
    ];

    /**
     * The public `uuid` is generated; the primary key stays an integer.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContractStatus::class,
            'signing_token' => 'encrypted',
            'rental' => 'array',
            'sent_at' => 'datetime',
            'signed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notionLinkTitle(): string
    {
        return $this->title;
    }

    public function notionLinkDescription(): string
    {
        return "Link the contract “{$this->title}” to its page in the Notion rentals database.";
    }
}
