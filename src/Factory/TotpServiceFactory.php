<?php

namespace Zfegg\Admin\Admin\Factory;

use Psr\Container\ContainerInterface;
use RemoteMerge\Totp\TotpFactory;
use Zfegg\Admin\Admin\TotpService;

class TotpServiceFactory
{
    public function __invoke(ContainerInterface $container): TotpService
    {
        $admin = $container->get('config')['admin'] ?? [];

        return new TotpService(
            TotpFactory::create(),
            (bool) ($admin['user_totp_required'] ?? false),
            (string) ($admin['totp_issuer'] ?? 'Admin'),
            (string) ($admin['totp_label'] ?? '{username}'),
        );
    }
}
