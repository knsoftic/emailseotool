<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Campaign filters saved under a name (see CampaignAudience::filters()).
 *
 * @property array<string, mixed> $filters
 */
class SavedAudience extends Model
{
    /** Most saved filters a user can keep. */
    public const MAX_PER_USER = 30;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'filters'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['filters' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
