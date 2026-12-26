<?php

namespace Zfegg\Admin\Admin\Repository;

use Doctrine\ORM\EntityRepository;
use Zfegg\Admin\Admin\Entity\User;

class Users extends EntityRepository
{

    public function validate(string $account, string $password): ?User
    {
        $dql = sprintf(
            "SELECT u FROM %s u WHERE (u.username = ?1 OR u.email = ?1) AND u.status >= 1",
            User::class
        );
        $qb = $this->getEntityManager()->createQuery($dql)
            ->setParameter(1, $account);

        /** @var \zfegg\Admin\Admin\Entity\User $user */
        if (! $user = $qb->getOneOrNullResult()) {
            return null;
        }

        if (! $user->isValidPassword($password)) {
            return null;
        }

        return $user;
    }
}
