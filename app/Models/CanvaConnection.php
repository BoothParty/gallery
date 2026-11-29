<?php

namespace App\Models;

use Database\Factories\CanvaConnectionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The app's one link to Canva: the tokens of the Canva user whose folder holds
 * the frames. The sync runs without anyone signed in, so it belongs to the
 * app rather than to an admin.
 */
class CanvaConnection extends Model
{
    /** @use HasFactory<CanvaConnectionFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'access_token',
        'refresh_token',
        'expires_at',
        'user_id',
        'last_synced_at',
    ];

    /**
     * The tokens act on the Canva account on their own.
     *
     * @var list<string>
     */
    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * The connection in use; there is never more than one.
     */
    public static function current(): ?self
    {
        return self::query()->latest('id')->first();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
