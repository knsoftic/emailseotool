<?php

namespace App\Services\Marketing;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * An account requester shares one of their templates with their users:
 * each user gets their own copy (they can edit or delete it). Sharing the
 * same template again replaces the copy that user got from it before.
 */
class TemplateSharer
{
    /**
     * @param  Collection<int, User>  $users  Users who belong to $from (requester_id).
     * @return array{created: int, updated: int}
     *
     * @throws InvalidArgumentException When the template is not $from's, or a user does not belong to them.
     */
    public function share(User $from, EmailTemplate $template, Collection $users): array
    {
        if ((int) $template->user_id !== $from->id) {
            throw new InvalidArgumentException('Only your own templates can be shared.');
        }

        $created = 0;
        $updated = 0;

        foreach ($users as $user) {
            if ((int) $user->requester_id !== $from->id) {
                throw new InvalidArgumentException("{$user->name} is not one of your users.");
            }

            DB::transaction(function () use ($from, $template, $user, &$created, &$updated) {
                $copy = $user->emailTemplates()->where('shared_from_id', $template->id)->lockForUpdate()->first();

                if ($copy !== null) {
                    $copy->forceFill([
                        'subject' => $template->subject,
                        'body' => $template->body,
                        'shared_by' => $from->id,
                    ])->save();
                    $updated++;

                    return;
                }

                $copy = new EmailTemplate([
                    'name' => $this->freeName($user, $template->name, $from),
                    'subject' => $template->subject,
                    'body' => $template->body,
                ]);
                $copy->forceFill([
                    'user_id' => $user->id,
                    'shared_from_id' => $template->id,
                    'shared_by' => $from->id,
                ])->save();
                $created++;
            });
        }

        return ['created' => $created, 'updated' => $updated];
    }

    /** The template's name, or "Name (from Ali)", "Name (from Ali) 2" ... when the user already has one with that name. */
    private function freeName(User $user, string $name, User $from): string
    {
        $taken = fn (string $candidate) => $user->emailTemplates()->where('name', $candidate)->exists();

        if (! $taken($name)) {
            return $name;
        }

        $first = Str::limit(Str::of($from->name)->trim()->explode(' ')->first() ?: $from->username, 30, '');
        $base = Str::limit($name, 120 - Str::length(" (from {$first}) 99"), '').' (from '.$first.')';

        for ($n = 1; $n <= 99; $n++) {
            $candidate = $n === 1 ? $base : "{$base} {$n}";
            if (! $taken($candidate)) {
                return $candidate;
            }
        }

        return Str::limit($name, 100, '').' '.Str::lower(Str::random(8));
    }
}
