<?php

declare(strict_types=1);

namespace OpenInventory\Support;

final class Passwords
{
    /** bcrypt is used explicitly so that hashes stay portable between hosts. */
    private const OPTIONS = ['cost' => 12];

    /** bcrypt only uses the first 72 bytes of a password. */
    public const MAX_BYTES = 72;

    private const ALPHABET = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private static ?string $dummyHash = null;

    public static function hash(#[\SensitiveParameter] string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, self::OPTIONS);
    }

    public static function verify(#[\SensitiveParameter] string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    public static function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_BCRYPT, self::OPTIONS);
    }

    /**
     * Verifies against a throw-away hash so that the response time does not
     * reveal whether an account exists.
     */
    public static function verifyDummy(#[\SensitiveParameter] string $password): void
    {
        self::$dummyHash ??= self::hash(bin2hex(random_bytes(16)));
        password_verify($password, self::$dummyHash);
    }

    public static function generate(int $length = 14): string
    {
        $max = strlen(self::ALPHABET) - 1;
        do {
            $password = '';
            for ($i = 0; $i < $length; $i++) {
                $password .= self::ALPHABET[random_int(0, $max)];
            }
        } while (preg_match('/[a-z]/', $password) !== 1 || preg_match('/[A-Z]/', $password) !== 1 || preg_match('/\d/', $password) !== 1);

        return $password;
    }

    /**
     * Returns a translation key describing the problem, or null if the password is acceptable.
     */
    public static function validate(#[\SensitiveParameter] string $password, int $minLength, string $email = ''): ?string
    {
        if (mb_strlen($password) < $minLength) {
            return 'password.too_short';
        }
        if (strlen($password) > self::MAX_BYTES) {
            return 'password.too_long';
        }
        if ($email !== '' && mb_strtolower($password) === mb_strtolower($email)) {
            return 'password.equals_email';
        }
        if (count(array_unique(mb_str_split($password))) < 4) {
            return 'password.too_simple';
        }

        return null;
    }
}
