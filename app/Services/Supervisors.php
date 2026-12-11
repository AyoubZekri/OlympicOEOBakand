<?php

namespace App\Services;

use App\Models\Task;
use App\Models\User;

/**
 * The members whose post is «مشرف» (supervisor): their tasks and appointments are theirs alone. No one else sees
 * them (the home page, the appointments, the alerts, a task's messages), whatever rights they have. A task they share
 * with another member stays that member's too.
 */
class Supervisors
{
    public const TYPE = 'supervisor';

    /** The supervisors hidden from this user: every supervisor but themself */
    public static function hiddenFor(User|int|null $user): array
    {
        $me = $user instanceof User ? (int) $user->id : (int) $user;

        return User::whereHas('individual', fn ($q) => $q->where('type', self::TYPE))->pluck('id')
            ->map(fn ($id) => (int) $id)->reject(fn ($id) => $id === $me)->values()->all();
    }

    /** A query of tasks: none given to a supervisor hidden from this user */
    public static function limitTasks($query, User|int|null $user)
    {
        $hidden = self::hiddenFor($user);
        if (!$hidden) {
            return $query;
        }

        $me = $user instanceof User ? (int) $user->id : (int) $user;

        // Unless this user is given it too: a task they share with a supervisor stays theirs
        return $query->where(fn ($q) => $q
            ->where(fn ($q) => $q->whereNotIn('assignee_id', $hidden)->whereDoesntHave('members', fn ($m) => $m->whereIn('users.id', $hidden)))
            ->orWhere('assignee_id', $me)
            ->orWhereHas('members', fn ($m) => $m->where('users.id', $me)));
    }

    /** Is this task given to a supervisor hidden from this user? */
    public static function hides(Task $task, User|int|null $user): bool
    {
        $me = $user instanceof User ? (int) $user->id : (int) $user;
        $members = [(int) $task->assignee_id, ...$task->memberIds()];
        if (in_array($me, $members, true)) {
            return false;
        }

        return (bool) array_intersect($members, self::hiddenFor($user));
    }
}
