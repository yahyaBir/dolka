<?php

namespace App\Repository;

use App\Util\TurkishText;
use Doctrine\ORM\QueryBuilder;

/**
 * Yöneticinin/depocunun tuttuğu kısa ad listeleri (makine tipi, kategori, marka, tedarikçi) için ortak sorgular.
 * Varlıkta getName(), isActive() ve "name", "active" alanları olmalı.
 */
trait NamedListTrait
{
    /**
     * UniqueEntity(repositoryMethod: 'findBySimilarName') için: adı büyük/küçük harf ve boşluk farkı
     * gözetmeden aynı olan kayıtlar. Listeler küçük olduğundan karşılaştırma PHP'de, Türkçe kurallarla yapılır.
     *
     * @param array{name: string} $criteria
     *
     * @return list<object>
     */
    public function findBySimilarName(array $criteria): array
    {
        $wanted = TurkishText::normalize((string) $criteria['name']);

        return array_values(array_filter(
            $this->findAll(),
            static fn (object $entity) => TurkishText::normalize($entity->getName()) === $wanted,
        ));
    }

    /** @return list<object> Aktifler önce, ada göre. */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['active' => 'DESC', 'name' => 'ASC']);
    }

    /** Formlarda seçim listesi: aktif kayıtlar + (düzenlemede) mevcut seçim pasif olsa bile. */
    public function createSelectableQueryBuilder(?object $current = null): QueryBuilder
    {
        $qb = $this->createQueryBuilder('x')->andWhere('x.active = true')->orderBy('x.name', 'ASC');
        if (null !== $current?->getId()) {
            $qb->orWhere('x.id = :current')->setParameter('current', $current->getId());
        }

        return $qb;
    }
}
