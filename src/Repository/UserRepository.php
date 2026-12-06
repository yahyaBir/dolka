<?php

namespace App\Repository;

use App\Entity\User;
use App\Util\TurkishText;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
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

        if ('active' === $status) {
            $qb->andWhere('u.active = true');
        } elseif ('inactive' === $status) {
            $qb->andWhere('u.active = false');
        }
        $users = $qb->getQuery()->getResult();

        // Metin araması PHP'de: SQL LOWER() Türkçe I/ı/İ harflerini doğru çevirmiyor.
        if ($q) {
            $users = array_values(array_filter($users, static fn (User $u) => TurkishText::matches($q, $u->getFullName(), $u->getUsername())));
        }

        return $users;
    }

    /**
     * Formlardaki kişi seçimi (proje sorumlusu, alt görev sorumlusu): aktif kullanıcılar
     * + düzenlenen kayıttaki mevcut kişi (sonradan pasife alınmış olsa bile; yoksa kayıt sessizce boşalırdı).
     */
    public function createAssignableQueryBuilder(?User $current = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('u')->andWhere('u.active = true')->orderBy('u.fullName', 'ASC');
        if (null !== $current?->getId()) {
            $qb->orWhere('u.id = :current')->setParameter('current', $current->getId());
        }

        return $qb;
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
