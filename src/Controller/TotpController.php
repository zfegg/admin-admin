<?php

namespace Zfegg\Admin\Admin\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Mezzio\Authentication\AuthenticationMiddleware;
use Mezzio\Authentication\UserInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Psr\Http\Message\ResponseInterface;
use Zfegg\Admin\Admin\Entity\User;
use Zfegg\Admin\Admin\LoginService;
use Zfegg\Admin\Admin\TotpService;
use Zfegg\ContentValidation\ContentValidationMiddleware;
use Zfegg\PsrMvc\Attribute\FromBody;
use Zfegg\PsrMvc\Attribute\HttpPost;
use Zfegg\PsrMvc\Attribute\Route;
use Zfegg\PsrMvc\Exception\AccessDeniedHttpException;

#[Route(
    '/api/user/totp/[action]',
    [
        SessionMiddleware::class,
        AuthenticationMiddleware::class,
        ContentValidationMiddleware::class,
    ],
    'api.user.totp.[action]'
)]
class TotpController
{
    public function __construct(
        private EntityManagerInterface $em,
        private TotpService $totp,
    ) {
    }

    #[HttpPost]
    public function setup(UserInterface $auth, SessionInterface $session): ResponseInterface
    {
        /** @var User $user */
        $user = $this->em->find(User::class, $auth->getIdentity());
        if ($user->isTotpEnabled()) {
            throw new AccessDeniedHttpException('已绑定两步验证');
        }

        $secret = $this->totp->generateSecret();
        $session->set(LoginService::PENDING, [
            'user_id' => $user->getId(),
            'failures' => 0,
            'mode' => 'bind',
            'secret' => $secret,
        ]);

        return new JsonResponse([
            'secret' => $secret,
            'otpauth_url' => $this->totp->provisioningUri($secret, $user),
        ]);
    }

    #[HttpPost(options: ['schema' => 'zfegg-admin-admin:///auth.totp.json'])]
    public function confirm(
        #[FromBody(root: true)]
        array $data,
        UserInterface $auth,
        SessionInterface $session,
    ): ResponseInterface
    {
        $pending = $session->get(LoginService::PENDING);
        $secret = is_array($pending) ? ($pending['secret'] ?? null) : null;
        if (! $secret || (int) ($pending['user_id'] ?? 0) !== (int) $auth->getIdentity()) {
            throw new AccessDeniedHttpException('请先获取绑定信息');
        }

        if (! $this->totp->verify($secret, (string) $data['code'])) {
            throw new AccessDeniedHttpException('验证码错误');
        }

        /** @var User $user */
        $user = $this->em->find(User::class, $auth->getIdentity());
        $user->setTotpSecret($secret);
        $user->setTotpEnabledAt(new \DateTime());
        $this->em->flush();
        $session->unset(LoginService::PENDING);

        return new EmptyResponse();
    }

    #[HttpPost(options: ['schema' => 'zfegg-admin-admin:///user.totp-disable.json'])]
    public function disable(
        #[FromBody(root: true)]
        array $data,
        UserInterface $auth,
    ): ResponseInterface
    {
        if ($this->totp->totpRequired()) {
            throw new AccessDeniedHttpException('系统要求必须启用两步验证');
        }

        /** @var User $user */
        $user = $this->em->find(User::class, $auth->getIdentity());
        if (! $user->isValidPassword((string) $data['password'])) {
            throw new AccessDeniedHttpException('密码错误');
        }
        if (! $user->isTotpEnabled() || ! $this->totp->verify((string) $user->getTotpSecret(), (string) $data['code'])) {
            throw new AccessDeniedHttpException('验证码错误');
        }

        $user->clearTotp();
        $this->em->flush();

        return new EmptyResponse();
    }
}
