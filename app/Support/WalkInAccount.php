<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Pet owner accounts a clerk creates during an emergency walk-in, for owners who had none.
 * They start on a default password ("{FirstName}123") the clerk reads out to the owner,
 * and must_change_password makes the owner choose their own on first login
 * (EnsurePasswordIsChanged → PasswordSetupController).
 */
final class WalkInAccount
{
    /** Used when the first name has no letters left once cleaned (e.g. only symbols). */
    private const FALLBACK_NAME = 'Petowner';

    /**
     * @param  array{first_name: string, last_name: string, email: string, phone: string}  $owner
     * @return array{user: User, password: string}
     */
    public static function create(array $owner): array
    {
        $password = self::defaultPassword($owner['first_name']);

        $user = User::create([
            'name' => RegistrationRules::fullName($owner),
            'username' => self::uniqueUsername($owner['first_name'], $owner['last_name']),
            'email' => $owner['email'],
            'phone' => $owner['phone'],
            'password' => $password,
            'role' => Role::CUSTOMER,
            'status' => User::STATUS_ACTIVE,
            'must_change_password' => true,
        ]);

        return ['user' => $user, 'password' => $password];
    }

    /**
     * "{FirstName}123" from the first word of the first name, in plain letters:
     * "juan carlos" → "Juan123", "JOSÉ" → "Jose123", "Ma. Luisa" → "Ma123".
     */
    public static function defaultPassword(string $firstName): string
    {
        $firstWord = strtok(trim($firstName), " \t\n") ?: '';
        $letters = preg_replace('/[^A-Za-z]/', '', Str::ascii($firstWord)) ?? '';

        return ucfirst(strtolower($letters !== '' ? $letters : self::FALLBACK_NAME)).'123';
    }

    /** Lowercase first + last name ("juandelacruz"), numbered if taken ("juandelacruz2"). */
    public static function uniqueUsername(string $firstName, string $lastName): string
    {
        $base = strtolower(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($firstName.$lastName)) ?? '');
        $base = substr(str_pad($base, 3, '0'), 0, 40);

        $username = $base;
        for ($n = 2; User::query()->where('username', $username)->exists(); $n++) {
            $username = $base.$n;
        }

        return $username;
    }
}
