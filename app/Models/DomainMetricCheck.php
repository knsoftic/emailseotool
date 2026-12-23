<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One domain a user checked (their list of checks and their daily limit). */
class DomainMetricCheck extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['user_id', 'domain_metric_id'];

    /** @return BelongsTo<DomainMetric, $this> */
    public function metric(): BelongsTo
    {
        return $this->belongsTo(DomainMetric::class, 'domain_metric_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
