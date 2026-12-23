<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Whether a feature from App\Support\Features is public (everyone) or still
 * in beta (only beta testers). No row means beta.
 */
class FeatureFlag extends Model
{
    /** @var list<string> */
    protected $fillable = ['key', 'is_public', 'made_public_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'made_public_at' => 'datetime',
        ];
    }
}
