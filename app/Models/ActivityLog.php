<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing a user did (logged in, added contacts, saved a template...).
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    /** Action groups for the admin filter: prefix => label. */
    public const GROUPS = [
        'login' => 'Logins',
        'contact' => 'Contacts',
        'template' => 'Templates',
        'security' => 'Security',
        'mailbox' => 'Mailboxes read by teachers',
    ];

    protected $fillable = ['action', 'description', 'by_admin'];

    protected function casts(): array
    {
        return [
            'by_admin' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Bootstrap icon for the action. */
    public function icon(): string
    {
        return match (true) {
            $this->action === 'login' => 'bi-box-arrow-in-right',
            str_ends_with($this->action, 'deleted') => 'bi-trash',
            str_starts_with($this->action, 'contact') => 'bi-person-lines-fill',
            str_starts_with($this->action, 'template') => 'bi-file-earmark-richtext',
            str_starts_with($this->action, 'security') => 'bi-shield-lock',
            str_starts_with($this->action, 'mailbox') => 'bi-envelope-open',
            default => 'bi-activity',
        };
    }
}
