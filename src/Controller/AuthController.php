<?php

namespace Zfegg\Admin\Admin\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use Mezzio\Authentication\UserInterface;
use Mezzio\Session\SessionInterface;
use Mezzio\Session\SessionMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Zfegg\Admin\Admin\Entity\User;
use Zfegg\Admin\Admin\LoginService;
use Zfegg\Admin\Admin\TotpService;
use Zfegg\ContentValidation\ContentValidationMiddleware;
use Zfegg\PsrMvc\Attribute\FromBody;
use Zfegg\PsrMvc\Attribute\HttpGet;
use Zfegg\PsrMvc\Attribute\HttpPost;
use Zfegg\PsrMvc\Attribute\Route;
use Zfegg\PsrMvc\Exception\AccessDeniedHttpException;

#[Route('/api/[controller]/[action]', [SessionMiddleware::class])]
class AuthController
{
    public function __construct(
        private EntityManagerInterface $em,
        private LoginService $login,
        private TotpService $totp,
    ) {
    }

    #[HttpPost(
        middlewares: [ContentValidationMiddleware::class],
        options: ['schema' => 'zfegg-admin-admin:///auth.login.json'])
    ]
    public function login(
        #[FromBody(root: true)]
        array            $data,
        SessionInterface $session,
        ServerRequestInterface $request,
    ): ResponseInterface
    {
        /** @var User|null $user */
        $user = $this->em->getRepository(User::class)->validate($data['account'], $data['password']);
        if (! $user) {
            throw new AccessDeniedHttpException('账号或密码错误');
        }

        if ($user->isTotpEnabled()) {
            $this->login->beginPending($session, $user, 'verify');

            return new JsonResponse(['totp_required' => true]);
        }

        if ($this->totp->totpRequired()) {
            $this->login->beginPending($session, $user, 'setup');

            return new JsonResponse(['totp_setup_required' => true]);
        }

        $this->login->complete($session, $user, $request->getAttribute('ip_address'));

        return new EmptyResponse();
    }

    #[HttpPost(
        middlewares: [ContentValidationMiddleware::class],
        options: ['schema' => 'zfegg-admin-admin:///auth.totp.json'])
    ]
    public function totp(
        #[FromBody(root: true)]
        array $data,
        SessionInterface $session,
        ServerRequestInterface $request,
    ): ResponseInterface
    {
        $user = $this->login->pendingUser($session, 'verify');
        if (! $user || ! $user->isTotpEnabled()) {
            throw new AccessDeniedHttpException('请先登录');
        }

        if (! $this->totp->verify((string) $user->getTotpSecret(), (string) $data['code'])) {
            $failures = $this->login->recordFailure($session);
            throw new AccessDeniedHttpException($failures >= 5 ? '验证失败次数过多，请重新登录' : '验证码错误');
        }

        $this->login->complete($session, $user, $request->getAttribute('ip_address'));

        return new EmptyResponse();
    }

    #[HttpPost]
    public function totpSetup(SessionInterface $session): ResponseInterface
    {
        $user = $this->login->pendingUser($session, 'setup');
        if (! $user) {
            throw new AccessDeniedHttpException('请先登录');
        }

        $pending = $this->login->pending($session);
        $secret = $pending['secret'] ?? $this->totp->generateSecret();
        $pending['secret'] = $secret;
        $session->set(LoginService::PENDING, $pending);

        return new JsonResponse([
            'secret' => $secret,
            'otpauth_url' => $this->totp->provisioningUri($secret, $user),
        ]);
    }

    #[HttpPost(
        middlewares: [ContentValidationMiddleware::class],
        options: ['schema' => 'zfegg-admin-admin:///auth.totp.json'])
    ]
    public function totpConfirm(
        #[FromBody(root: true)]
        array $data,
        SessionInterface $session,
        ServerRequestInterface $request,
    ): ResponseInterface
    {
        $user = $this->login->pendingUser($session, 'setup');
        $pending = $this->login->pending($session);
        $secret = $pending['secret'] ?? null;
        if (! $user || ! $secret) {
            throw new AccessDeniedHttpException('请先获取绑定信息');
        }

        if (! $this->totp->verify($secret, (string) $data['code'])) {
            $failures = $this->login->recordFailure($session);
            throw new AccessDeniedHttpException($failures >= 5 ? '验证失败次数过多，请重新登录' : '验证码错误');
        }

        $user->setTotpSecret($secret);
        $user->setTotpEnabledAt(new \DateTime());
        $this->login->complete($session, $user, $request->getAttribute('ip_address'));

        return new EmptyResponse();
    }

    #[HttpGet]
    public function logout(
        SessionInterface $session,
    ): void
    {
        $session->clear();
    }

    public static function writeSession(SessionInterface $session, User $user): void
    {
        $session->set(UserInterface::class, [
            'identifier' => $user->getId(),
            'user' => [
                'real_name' => $user->getRealName(),
                'email' => $user->getEmail(),
                'admin' => $user->isAdmin(),
            ],
        ]);
        $session->regenerate();
    }
}
