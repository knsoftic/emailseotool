<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Settings the admin enters in the panel, such as API keys. Values are
 * stored encrypted with the app key, and only kept decrypted in memory for
 * one request (never in the cache store).
 */
class AppSetting extends Model
{
    /** Container key of this request's decrypted settings. */
    private const MEMO = 'app-settings.loaded';

    /** @var list<string> */
    protected $fillable = ['key', 'value'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['value' => 'encrypted'];
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (! app()->bound(self::MEMO)) {
            app()->instance(self::MEMO, self::query()->get()->mapWithKeys(fn (self $s) => [$s->key => $s->value])->all());
        }
        $value = app(self::MEMO)[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    /** Empty or null removes the setting. */
    public static function put(string $key, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            self::query()->where('key', $key)->delete();
        } else {
            self::query()->updateOrCreate(['key' => $key], ['value' => trim($value)]);
        }
        app()->forgetInstance(self::MEMO);
    }
}
