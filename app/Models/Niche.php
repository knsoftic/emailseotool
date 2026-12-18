<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A niche the admin offers for contacts (General, News, Entertainment, ...).
 * Contacts keep the niche as text, so renaming one updates its contacts.
 */
class Niche extends Model
{
    public const MAX = 200;

    /**
     * @var list<string>
     */
    protected $fillable = ['name'];

    /**
     * Every niche name, A–Z.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        return static::query()->orderBy('name')->pluck('name')->all();
    }

    /**
     * The listed spelling of a niche typed in any case ("news" → "News"), or null.
     *
     * @param  list<string>|null  $names
     */
    public static function match(?string $input, ?array $names = null): ?string
    {
        $value = mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $input) ?? ''));
        if ($value === '') {
            return null;
        }

        foreach ($names ?? static::names() as $name) {
            if (mb_strtolower($name) === $value) {
                return $name;
            }
        }

        return null;
    }
}
