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

    /** Anyone but a supervisor edits or deletes a task, an appointment or a goal this long after it was added, no later */
    public const EDIT_MINUTES = 10;

    public static function isSupervisor(?User $user): bool
    {
        // Asked once per member (a list asks it for every task)
        static $known = [];

        return $user !== null && ($known[$user->id] ??= $user->individual()->where('type', self::TYPE)->exists());
    }

    /**
     * Until when this user may still edit or delete what was added at $createdAt (ms since 1970, for the app to
     * hide its buttons after): null when there is no limit (a supervisor)
     */
    public static function editableUntil(?User $user, $createdAt): ?int
    {
        if ($user === null || self::isSupervisor($user)) {
            return null;
        }

        return $createdAt ? $createdAt->copy()->addMinutes(self::EDIT_MINUTES)->getTimestampMs() : 0;
    }

    /** Still within the ten minutes? (always, for a supervisor) */
    public static function canEdit(?User $user, $createdAt): bool
    {
        $until = self::editableUntil($user, $createdAt);

        return $until === null || now()->getTimestampMs() <= $until;
    }

    /** Past the ten minutes (anyone but a supervisor): refused (their rights are checked apart) */
    public static function guardEdit(?User $user, $createdAt): void
    {
        abort_unless(self::canEdit($user, $createdAt), 403, 'لا يمكن التعديل أو الحذف بعد مرور ' . self::EDIT_MINUTES . ' دقائق على الإضافة');
    }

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
