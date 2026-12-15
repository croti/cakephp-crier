<?php
declare(strict_types=1);

namespace Crier\Comment;

use Cake\Utility\Security;

/**
 * Simple protection of the comment form against bots, without cookies or
 * outside services: a hidden field people leave empty (honeypot) and a
 * signed time stamp, so that a form sent too fast or too late is refused.
 */
final class SpamGuard
{
    /**
     * Name of the field that must stay empty.
     */
    public const HONEYPOT = 'website';

    /**
     * Name of the field with the signed time stamp.
     */
    public const TOKEN = 'crier_t';

    /**
     * A form older than this (seconds) must be loaded again.
     */
    public const MAX_AGE = 86400;

    /**
     * @param int|null $time Time the form is shown; now by default
     * @return string Time stamp with signature
     */
    public static function token(?int $time = null): string
    {
        $time ??= time();

        return $time . '.' . self::sign((string)$time);
    }

    /**
     * Whether the sent form looks like a person's.
     *
     * @param array<string, mixed> $data Sent form data
     * @param int $minSeconds Least time between showing and sending
     * @param int|null $now Now, for tests
     * @return bool
     */
    public static function isHuman(array $data, int $minSeconds, ?int $now = null): bool
    {
        $now ??= time();
        $honeypot = $data[self::HONEYPOT] ?? '';
        if (!is_string($honeypot) || $honeypot !== '') {
            return false;
        }
        $token = $data[self::TOKEN] ?? null;
        if (!is_string($token) || !preg_match('/^(\d{1,12})\.([0-9a-f]{64})$/', $token, $match)) {
            return false;
        }
        if (!hash_equals(self::sign($match[1]), $match[2])) {
            return false;
        }
        $age = $now - (int)$match[1];

        return $age >= $minSeconds && $age <= self::MAX_AGE;
    }

    /**
     * Keyed hash of an IP address, to count comments from one address
     * without storing it.
     *
     * @param string $ip IP address
     * @return string
     */
    public static function ipHash(string $ip): string
    {
        return hash_hmac('sha256', 'crier-ip|' . $ip, Security::getSalt());
    }

    /**
     * @param string $value Value
     * @return string
     */
    private static function sign(string $value): string
    {
        return hash_hmac('sha256', 'crier-comment|' . $value, Security::getSalt());
    }
}
