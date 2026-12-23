<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Last known SEO scores of a domain (App\Services\Seo\DomainMetrics),
 * shared by all users so a domain is not paid for twice in a week.
 */
class DomainMetric extends Model
{
    /** @var list<string> */
    protected $fillable = ['domain', 'moz_da', 'moz_pa', 'moz_spam_score', 'ahrefs_dr', 'opr_score', 'opr_rank', 'errors', 'checked_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'moz_da' => 'integer',
            'moz_pa' => 'integer',
            'moz_spam_score' => 'integer',
            'ahrefs_dr' => 'float',
            'opr_score' => 'float',
            'opr_rank' => 'integer',
            'errors' => 'array',
            'checked_at' => 'datetime',
        ];
    }
}
