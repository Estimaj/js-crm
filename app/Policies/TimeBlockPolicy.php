<?php

namespace App\Policies;

use App\Models\TimeBlock;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Only the Staff member a Time block belongs to can change or remove it.
 * Anyone else is told it does not exist.
 */
class TimeBlockPolicy
{
    public function update(User $user, TimeBlock $block): Response
    {
        return $this->owner($user, $block);
    }

    public function delete(User $user, TimeBlock $block): Response
    {
        return $this->owner($user, $block);
    }

    private function owner(User $user, TimeBlock $block): Response
    {
        return $block->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
