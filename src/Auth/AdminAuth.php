<?php
declare(strict_types=1);

namespace PicPakFeeder\Auth;

use PicPakFeeder\Db\UserRepository;
use PicPakFeeder\Http\SessionStore;

final class AdminAuth
{
    public const IDLE_TIMEOUT_S = 3600;
    public const MIN_PASSWORD_LENGTH = 12;

    public function __construct(private readonly UserRepository $users)
    {
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    /** @return int|null User-ID bei Erfolg */
    public function verify(string $username, string $password): ?int
    {
        $user = $this->users->findByUsername($username);
        if ($user === null) {
            // Gleiche Rechenzeit wie bei existierendem Nutzer (kein User-Enumeration-Timing)
            password_verify($password, '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHRzb21lc2FsdA$7d0lF4Q8u0E7c7p7lU2lZ2cJ4nQ5mKk1y7hV0sQ8a2M');
            return null;
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            return null;
        }
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        if (password_needs_rehash((string) $user['password_hash'], $algo)) {
            $this->users->updatePasswordHash((int) $user['id'], self::hashPassword($password));
        }
        return (int) $user['id'];
    }

    public static function login(SessionStore $session, int $userId, \DateTimeImmutable $now): void
    {
        $session->regenerate();
        $session->set('user_id', $userId);
        $session->set('last_activity', $now->getTimestamp());
    }

    /** Liefert die User-ID der aktiven Sitzung (und verlängert sie) oder null. */
    public static function currentUserId(SessionStore $session, \DateTimeImmutable $now): ?int
    {
        $userId = $session->get('user_id');
        $last = $session->get('last_activity');
        if (!is_int($userId) || !is_int($last)) {
            return null;
        }
        if ($now->getTimestamp() - $last > self::IDLE_TIMEOUT_S) {
            $session->destroy();
            return null;
        }
        $session->set('last_activity', $now->getTimestamp());
        return $userId;
    }
}
