<?php

namespace App\Services;

use App\Models\Individual;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every member has a user account (users table, linked by individuals.user_id):
 *   - email: the member's email, or a generated one (member<id>@oeo.com) when the member has none
 *   - password: random unless one is chosen (a role's window), kept with an encrypted copy so it can be shown and handed over from the users page
 *   - no role
 * The account's name and email follow the member when the member is edited, and the member follows the account.
 * Deleting a member deletes its account (unless that loses history, see deleteFor); deleting an account keeps the member.
 */
class MemberAccount
{
    /** Domain of the generated emails, for members without an email */
    public const GENERATED_DOMAIN = 'oeo.com';
    /** The domain used before: accounts made then keep their email, still known as generated */
    private const OLD_GENERATED_DOMAIN = 'members.olympic-oeo.local';

    /** Is this one of the generated emails (not the member's own)? */
    public static function isGenerated(?string $email): bool
    {
        $email = (string) $email;
        return str_ends_with($email, '@' . self::OLD_GENERATED_DOMAIN)
            || (bool) preg_match('/^member\d+@' . preg_quote(self::GENERATED_DOMAIN, '/') . '$/i', $email);
    }

    /** Is this email already the login of another account (not this member's own)? */
    public static function emailTaken(?string $email, ?Individual $member = null): bool
    {
        if (!$email) {
            return false;
        }
        return User::where('email', $email)
            ->when($member?->user_id, fn ($q) => $q->where('id', '!=', $member->user_id))
            ->exists();
    }

    /**
     * Create the member's account, or bring its name / email up to date.
     * Returns the account, and the password when the account was just created.
     *
     * @return array{user: User, password: ?string}
     */
    public static function sync(Individual $member): array
    {
        $name = trim(($member->first_name ?? '') . ' ' . ($member->last_name ?? '')) ?: 'عضو';
        $email = $member->email ?: self::generatedEmail($member);

        $user = $member->user_id ? User::find($member->user_id) : null;
        if ($user) {
            $user->name = $name;
            // The account keeps its current email if the new one belongs to someone else
            if ($user->email !== $email && !self::emailTaken($email, $member)) {
                $user->email = $email;
            }
            $user->save();
            return ['user' => $user, 'password' => null];
        }

        if (self::emailTaken($email)) {
            $email = self::generatedEmail($member);
        }
        $password = Str::password(12, symbols: false);
        $user = new User(['name' => $name, 'email' => $email, 'role_id' => null]);
        $user->setPasswordWithCopy($password);
        $user->save();

        $member->user_id = $user->id;
        $member->saveQuietly();

        return ['user' => $user, 'password' => $password];
    }

    /**
     * The other direction: a user account was edited, so its member follows.
     * The account's single name is split: first word → first name, the rest → last name ("أحمد بن علي" → أحمد / بن علي).
     * A generated email is not copied to the member (the member simply has no email).
     */
    public static function syncFromUser(User $user): void
    {
        $member = Individual::where('user_id', $user->id)->first();
        if (!$member) {
            return;
        }

        $words = preg_split('/\s+/u', trim((string) $user->name), -1, PREG_SPLIT_NO_EMPTY);
        if ($words) {
            $member->first_name = array_shift($words);
            // A one-word name keeps the member's last name
            if ($words) {
                $member->last_name = implode(' ', $words);
            }
        }
        $member->email = self::isGenerated($user->email) ? null : $user->email;
        $member->saveQuietly();
    }

    /**
     * The member is being deleted: delete its account too, unless that would lose history.
     * The account is kept (just no longer linked) when it is the signed-in user's own,
     * or when other records point to it (equipment, disciplinary, matches…).
     *
     * @return string|null why the account was kept, or null when it was deleted (or there was none)
     */
    public static function deleteFor(?int $userId, ?User $actor): ?string
    {
        $user = $userId ? User::find($userId) : null;
        if (!$user) {
            return null;
        }
        if ($actor && (int) $actor->id === (int) $user->id) {
            return 'لم يُحذف حساب المستخدم لأنه حسابك الحالي';
        }

        try {
            DB::transaction(function () use ($user) {
                $user->tokens()->delete();
                $user->delete();
            });
        } catch (QueryException) {
            return 'لم يُحذف حساب المستخدم لأنه مرتبط بسجلات أخرى (عتاد، إجراءات تأديبية، مباريات…)';
        }
        return null;
    }

    private static function generatedEmail(Individual $member): string
    {
        return "member{$member->id}@" . self::GENERATED_DOMAIN;
    }
}
