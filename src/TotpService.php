<?php

namespace Zfegg\Admin\Admin;

use RemoteMerge\Totp\TotpException;
use RemoteMerge\Totp\TotpFactory;
use RemoteMerge\Totp\TotpInterface;
use Zfegg\Admin\Admin\Entity\User;

class TotpService
{
    public function __construct(
        private TotpInterface $totp,
        private bool $userTotpRequired = false,
        private string $issuer = 'Admin',
        private string $label = '{username}',
    ) {
    }

    public function totpRequired(): bool
    {
        return $this->userTotpRequired;
    }

    public function generateSecret(): string
    {
        return $this->totp->generateSecret();
    }

    public function verify(string $secret, string $code): bool
    {
        try {
            return $this->totp->verifyCode($secret, $code, 1);
        } catch (TotpException) {
            return false;
        }
    }

    public function provisioningUri(string $secret, User $user): string
    {
        return $this->totp->generateUri(
            $secret,
            $this->totpLabel($user),
            $this->issuer,
        );
    }

    private function totpLabel(User $user): string
    {
        $label = strtr($this->label, [
            '{username}' => $user->getUsername(),
            '{email}' => (string) $user->getEmail(),
            '{id}' => (string) $user->getId(),
            '{real_name}' => (string) $user->getRealName(),
            '{issuer}' => $this->issuer,
        ]);
        $label = trim($label);

        return $label !== '' ? $label : $user->getUsername();
    }
}
