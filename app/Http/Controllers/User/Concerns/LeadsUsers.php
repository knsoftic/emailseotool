<?php

namespace App\Http\Controllers\User\Concerns;

use App\Models\User;
use Illuminate\Http\Request;

/** For the pages of users with a role such as "Teacher" about their own users. */
trait LeadsUsers
{
    /** Only their own users; anyone else is "not found". */
    private function ensureMine(Request $request, User $member): void
    {
        abort_unless((int) $member->requester_id === $request->user()->id, 404);
    }
}
