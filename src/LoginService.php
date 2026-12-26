<?php

namespace Zfegg\Admin\Admin;

use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Mezzio\Session\SessionInterface;
use Zfegg\Admin\Admin\Controller\AuthController;
use Zfegg\Admin\Admin\Entity\User;

class LoginService
{
    public const PENDING = 'totp_pending';

    public function __construct(
        private EntityManagerInterface $em,
        private TotpService $totp,
    ) {
    }

    public function complete(SessionInterface $session, User $user, ?string $ip): void
    {
        $user->setLastLoginIp($ip);
        $user->setLastLoginAt(new DateTime());
        $this->em->flush();
        $session->unset(self::PENDING);
        AuthController::writeSession($session, $user);
    }

    public function beginPending(SessionInterface $session, User $user, string $mode, ?string $secret = null): void
    {
        $session->unset(\Mezzio\Authentication\UserInterface::class);
        $session->set(self::PENDING, [
            'user_id' => $user->getId(),
            'failures' => 0,
            'mode' => $mode,
            'secret' => $secret,
        ]);
    }

    public function pending(SessionInterface $session): ?array
    {
        $pending = $session->get(self::PENDING);

        return is_array($pending) ? $pending : null;
    }

    public function pendingUser(SessionInterface $session, ?string $mode = null): ?User
    {
        $pending = $this->pending($session);
        if (! $pending || ($mode !== null && ($pending['mode'] ?? null) !== $mode)) {
            return null;
        }

        $user = $this->em->find(User::class, $pending['user_id']);

        return $user instanceof User ? $user : null;
    }

    public function recordFailure(SessionInterface $session): int
    {
        $pending = $this->pending($session) ?? ['failures' => 0];
        $pending['failures'] = (int) ($pending['failures'] ?? 0) + 1;
        if ($pending['failures'] >= 5) {
            $session->unset(self::PENDING);
        } else {
            $session->set(self::PENDING, $pending);
        }

        return $pending['failures'];
    }
}
