<?php

namespace App\Service;

use App\Entity\StockItem;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\MovementType;
use App\Util\Quantity;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Stok miktarını değiştirmenin TEK yolu. Her değişim bir StockMovement yazar
 * (önceki/sonraki miktar, kim, ne zaman, not). Kayıtlı kartta satır kilidiyle çalışır:
 * aynı anda iki çıkış yapılsa bile miktar doğru hesaplanır.
 *
 * Reddedilen bir işlem (stok yetersiz vb.) EntityManager'ı kapatmaz; aynı istekte form tekrar
 * gösterilebilir veya başka işlem yapılabilir (wrapInTransaction her hatada EM'i kapattığı için kullanılmaz).
 */
final class StockService
{
    /** DECIMAL(14,3) sütununa sığan en büyük değer. */
    public const MAX_QUANTITY = '99999999999.999';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockCodeGenerator $codes,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Yeni stok kartını kaydeder: kod verir, açılış miktarını "Açılış" hareketiyle yazar.
     * $openingQuantity saklama biçiminde ("125.500") veya basit sayı olmalı; kullanıcı metni Quantity::fromInput ile çevrilir.
     *
     * @throws \InvalidArgumentException miktar geçersizse
     */
    public function create(StockItem $item, string $openingQuantity, User $user): void
    {
        $quantity = $this->normalize($item, $openingQuantity, allowNegative: false);
        $this->assertFits($item, $quantity);

        $this->transactional(function () use ($item, $quantity, $user) {
            $this->codes->assign($item);
            $this->em->persist($item);
            $this->record($item, MovementType::Opening, $quantity, $user, null);
        });
    }

    /**
     * Miktarı değiştirir ve hareket yazar. $change işaretli: +giriş, −çıkış.
     * Stok eksiye düşemez.
     *
     * @throws \InvalidArgumentException miktar geçersizse veya stok yetmiyorsa
     */
    public function change(StockItem $item, MovementType $type, string $change, User $user, ?string $note = null): StockMovement
    {
        if (MovementType::Opening === $type) {
            throw new \InvalidArgumentException('Açılış hareketi yalnızca kart oluşturulurken yazılır.');
        }
        $change = $this->normalize($item, $change, allowNegative: true);

        return $this->transactional(function () use ($item, $type, $change, $user, $note) {
            if (null !== $item->getId()) {
                $this->em->lock($item, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($item);
            }
            $after = bcadd($item->getQuantity(), $change, Quantity::SCALE);
            if (bccomp($after, '0', Quantity::SCALE) < 0) {
                throw new \InvalidArgumentException(sprintf(
                    'Stok yetersiz: mevcut %s %s.',
                    Quantity::format($item->getQuantity()),
                    $item->getUnit()->symbol(),
                ));
            }
            $this->assertFits($item, $after);

            return $this->record($item, $type, $change, $user, $note);
        });
    }

    /**
     * Doğrulama hataları kartta veya hareket kaydında bir değişiklik yapılmadan atılır;
     * geri alma yalnızca veritabanını etkiler, EntityManager açık kalır.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    /**
     * Kartı sayılan/doğru miktara getirir. Fark, kart kilitlenip yeniden okunduktan sonra hesaplanır;
     * böylece arada yapılan bir hareket hedefi kaydırmaz.
     */
    public function adjustTo(StockItem $item, string $target, User $user, ?string $note = null): StockMovement
    {
        $target = $this->normalize($item, $target, allowNegative: false);

        return $this->transactional(function () use ($item, $target, $user, $note) {
            $this->em->lock($item, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($item);
            $change = bcsub($target, $item->getQuantity(), Quantity::SCALE);
            if (0 === bccomp($change, '0', Quantity::SCALE)) {
                throw new \InvalidArgumentException('Yazdığınız miktar mevcut miktarla aynı; düzeltme gerekmiyor.');
            }

            return $this->record($item, MovementType::Adjustment, $change, $user, $note);
        });
    }

    private function transactional(callable $work): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $result = $work();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    private function record(StockItem $item, MovementType $type, string $change, User $user, ?string $note): StockMovement
    {
        $before = $item->getQuantity();
        $after = bcadd($before, $change, Quantity::SCALE);

        $item->applyQuantity($after);
        $note = null === $note || '' === trim($note) ? null : mb_substr(trim($note), 0, 255);
        $movement = new StockMovement($item, $type, $change, $before, $after, $user, $note, $this->clock->now());
        $this->em->persist($movement);
        $this->em->flush();

        return $movement;
    }

    private function assertFits(StockItem $item, string $quantity): void
    {
        if (bccomp($quantity, self::MAX_QUANTITY, Quantity::SCALE) > 0) {
            throw new \InvalidArgumentException(sprintf('Miktar çok büyük (en fazla %s %s).', Quantity::format(self::MAX_QUANTITY), $item->getUnit()->symbol()));
        }
    }

    private function normalize(StockItem $item, string $input, bool $allowNegative): string
    {
        $quantity = Quantity::parse($input);
        if (null === $quantity) {
            throw new \InvalidArgumentException('Geçerli bir miktar yazın.');
        }
        if (!$allowNegative && bccomp($quantity, '0', Quantity::SCALE) < 0) {
            throw new \InvalidArgumentException('Miktar negatif olamaz.');
        }
        if (bccomp(ltrim($quantity, '-'), self::MAX_QUANTITY, Quantity::SCALE) > 0) {
            throw new \InvalidArgumentException('Miktar çok büyük.');
        }
        if (!$item->getUnit()->allowsFraction() && !Quantity::isWhole($quantity)) {
            throw new \InvalidArgumentException(sprintf('%s cinsinden miktar küsuratlı olamaz.', $item->getUnit()->label()));
        }

        return $quantity;
    }
}
