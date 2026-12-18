<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An uploaded contacts file waiting for the user's review (see ContactSheetAnalyzer).
 */
class ContactImport extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['filename', 'kind', 'has_header', 'update_existing', 'rows', 'columns'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_header' => 'boolean',
            'update_existing' => 'boolean',
            'rows' => 'array',
            'columns' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
