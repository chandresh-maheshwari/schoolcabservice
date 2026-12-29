<?php

namespace App\Policies;

use App\Models\Child;
use App\Models\User;

class ChildPolicy
{
    public function view(User $actor, Child $child): bool
    {
        return $actor->restrictChildren(Child::query())->whereKey($child->id)->exists();
    }

    public function update(User $actor, Child $child): bool
    {
        return $actor->restrictChildren(Child::query(), true)->whereKey($child->id)->exists();
    }

    public function delete(User $actor, Child $child): bool
    {
        return $this->update($actor, $child);
    }
}
