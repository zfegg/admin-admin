<?php

namespace Zfegg\Admin\Admin\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Laminas\Diactoros\Response\EmptyResponse;
use Mezzio\Authentication\AuthenticationMiddleware;
use Mezzio\Session\SessionMiddleware;
use Psr\Http\Message\ResponseInterface;
use Zfegg\Admin\Admin\Entity\User;
use Zfegg\Admin\Admin\Middleware\AuthorizationMiddleware;
use Zfegg\PsrMvc\Attribute\HttpPost;
use Zfegg\PsrMvc\Attribute\Route;
use Zfegg\PsrMvc\Exception\NotFoundHttpException;

#[Route(
    '/api/admin/users/{id:\d+}/totp-clear',
    [
        SessionMiddleware::class,
        AuthenticationMiddleware::class,
        AuthorizationMiddleware::class,
    ],
    'api.admin.users.totp-clear'
)]
class UserTotpClearController
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    #[HttpPost]
    public function clear(int $id): ResponseInterface
    {
        $user = $this->em->find(User::class, $id);
        if (! $user) {
            throw new NotFoundHttpException('用户不存在');
        }

        $user->clearTotp();
        $this->em->flush();

        return new EmptyResponse();
    }
}
