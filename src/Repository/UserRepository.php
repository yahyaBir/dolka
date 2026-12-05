<?php

namespace App\Repository;

use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->flush();
    }

    /** @return User[] */
    public function search(?string $q, ?string $status): array
    {
        $qb = $this->createQueryBuilder('u')->orderBy('u.active', 'DESC')->addOrderBy('u.fullName', 'ASC');

        if ($q) {
            $qb->andWhere('LOWER(u.fullName) LIKE :q OR LOWER(u.username) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower($q).'%');
        }
        if ('active' === $status) {
            $qb->andWhere('u.active = true');
        } elseif ('inactive' === $status) {
            $qb->andWhere('u.active = false');
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Verilen kullanıcı hariç aktif yönetici sayısı.
     * Düzenlenen kullanıcı bellekte zaten değişmiş olabilir (form verisi işlendi),
     * bu yüzden sayıma hiç katılmaz; yalnızca diğer kullanıcılar sayılır.
     */
    public function countOtherActiveAdmins(User $except): int
    {
        $others = $this->createQueryBuilder('u')
            ->andWhere('u.active = true')
            ->andWhere('u.id != :id')
            ->setParameter('id', $except->getId())
            ->getQuery()->getResult();

        return count(array_filter($others, static fn (User $u) => $u->isAdmin()));
    }
}
