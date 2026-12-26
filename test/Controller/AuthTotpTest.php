<?php

namespace ZfeggTest\Admin\Admin\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Mezzio\Session\Cache\CacheSessionPersistence;
use Mezzio\Session\SessionPersistenceInterface;
use Psr\Cache\CacheItemPoolInterface;
use RemoteMerge\Totp\TotpFactory;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Zfegg\Admin\Admin\Entity\User;
use Zfegg\Admin\Admin\Test\InitEntityTrait;
use Zfegg\Admin\Admin\TotpService;
use Zfegg\ExpressiveTest\AbstractActionTestCase;

class AuthTotpTest extends AbstractActionTestCase
{
    use InitEntityTrait;

    const SESS_COOKIE = 'PHPSESSION';

    protected function setUp(): void
    {
        parent::setUp();
        $this->container->setService(CacheItemPoolInterface::class, new ArrayAdapter());
        $this->container->setAlias(SessionPersistenceInterface::class, CacheSessionPersistence::class);
    }

    public function testUsernameLoginAndTotpChallenge(): void
    {
        $this->removeTestUser();
        $user = $this->initTestUser();

        $this->post('/api/auth/login', ['account' => $user->getUsername(), 'password' => '123123'])
            ->assertNoContent();

        $totp = $this->container->get(TotpService::class);
        $secret = $totp->generateSecret();
        $em = $this->container->get(EntityManagerInterface::class);
        /** @var User $user */
        $user = $em->find(User::class, $user->getId());
        $user->setTotpSecret($secret);
        $user->setTotpEnabledAt(new \DateTime());
        $em->flush();

        $response = $this->postJson('/api/auth/login', ['account' => $user->getEmail(), 'password' => '123123'])
            ->assertOk();
        $this->assertTrue($response->json()['totp_required']);

        $this->withCookie(self::SESS_COOKIE, $response->getCookie(self::SESS_COOKIE)->getValue());
        $this->withHeader('X-Requested-With', 'XMLHttpRequest');
        $this->get('/api/user')->assertStatus(401);

        $code = TotpFactory::create()->getCode($secret);
        $totpResponse = $this->postJson('/api/auth/totp', ['code' => $code])
            ->assertNoContent();
        $this->withCookie(self::SESS_COOKIE, $totpResponse->getCookie(self::SESS_COOKIE)->getValue());

        $this->get('/api/user')
            ->assertOk()
            ->assertJsonStructure(['real_name', 'admin']);

        $em->clear();
        $user = $em->find(User::class, $user->getId());
        $this->assertNotNull($user->getLastLoginAt());
        $this->assertTrue($user->isTotpEnabled());
    }

    public function testCreateUserWithoutEmail(): void
    {
        $admin = $this->initTestUser(['email' => 'admin@test.com', 'admin' => true]);
        $this->initSession($admin->getId(), [
            'email' => 'admin@test.com',
            'real_name' => 'Admin',
            'admin' => true,
        ]);
        $this->removeTestUser('nouser@test.com');
        $em = $this->container->get(EntityManagerInterface::class);
        $existing = $em->getRepository(User::class)->findOneBy(['username' => 'nouser']);
        if ($existing) {
            $em->remove($existing);
            $em->flush();
        }

        $response = $this->postJson('/api/admin/users', [
            'username' => 'nouser',
            'real_name' => 'No Email',
            'password' => '123123',
            'roles' => [],
            'admin' => false,
            'status' => 1,
        ]);
        $response->assertStatus(201);
        $json = $response->json();
        $this->assertSame('nouser', $json['username']);
        $this->assertArrayNotHasKey('totp_secret', $json);
        $this->assertFalse($json['totp_enabled']);
    }
}
