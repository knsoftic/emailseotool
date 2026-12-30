<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role the admin gives to users who lead other users, such as "Teacher"
 * (Admin > Roles). It says what they may do and what they see of the users
 * who belong to them; they never see anybody else's.
 *
 * An ordinary user has no role: users.role is "user", otherwise a key from here.
 */
class Role extends Model
{
    /** Key of the role that is always there. Its name can be changed. */
    public const TEACHER = 'requester';

    /**
     * Everything a role can allow, by group: permission => [title, help].
     * Each one is also a gate (App\Providers\AppServiceProvider).
     */
    public const PERMISSIONS = [
        'May do' => [
            'users.request' => ['Ask for new users', 'Sends you a request for a new user with a mailbox. You approve each one.'],
            'mailboxes.request' => ['Ask for mailboxes', 'Asks for another mailbox for one of their users. You approve each one.'],
            'templates.share' => ['Share templates', 'Gives their users a copy of their own email templates.'],
        ],
        'Sees of their own users' => [
            'team.email' => ['Email and phone', 'The login email and the phone number.'],
            'team.mailboxes' => ['Mailboxes', 'The mailbox addresses and how full they are.'],
            'team.messages' => ['Read their emails', 'Every email they receive and send, with replies and attachments. Only for reading.'],
            'team.plan' => ['Plan and limits', 'The plan, its limits and the day the account ends.'],
            'team.numbers' => ['Email numbers', 'How many emails were sent and received.'],
            'team.contacts' => ['Contacts', 'The websites with their email addresses, prices and status.'],
            'team.templates' => ['Templates', 'The email templates with a preview.'],
            'team.campaigns' => ['Campaigns', 'Each campaign with how many emails were delivered and answered.'],
            'team.activity' => ['Activity', 'The last login, and what they did in the panel.'],
            'team.screen-time' => ['Screen time', 'How long and on which pages they worked, by day.'],
        ],
    ];

    protected $fillable = ['name', 'description', 'permissions'];

    protected $attributes = ['permissions' => '[]'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }

    /** @return list<string> */
    public static function permissionNames(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::PERMISSIONS)));
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'key');
    }

    public function allows(string $permission): bool
    {
        return in_array($permission, $this->permissions, true);
    }

    public function isBuiltIn(): bool
    {
        return $this->key === self::TEACHER;
    }

    public function icon(): string
    {
        return $this->isBuiltIn() ? 'bi-mortarboard' : 'bi-person-badge';
    }
}
