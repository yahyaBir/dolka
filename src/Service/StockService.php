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
 */
final class StockService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockCodeGenerator $codes,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Yeni stok kartını kaydeder: kod verir, açılış miktarını "Açılış" hareketiyle yazar.
     *
     * @throws \InvalidArgumentException miktar geçersizse
     */
    public function create(StockItem $item, string $openingQuantity, User $user): void
    {
        $quantity = $this->normalize($item, $openingQuantity, allowNegative: false);

        $this->em->wrapInTransaction(function () use ($item, $quantity, $user) {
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

        return $this->em->wrapInTransaction(function () use ($item, $type, $change, $user, $note) {
            if (null !== $item->getId()) {
                $this->em->lock($item, LockMode::PESSIMISTIC_WRITE);
                $this->em->refresh($item);
            }

            return $this->record($item, $type, $change, $user, $note);
        });
    }

    private function record(StockItem $item, MovementType $type, string $change, User $user, ?string $note): StockMovement
    {
        $before = $item->getQuantity();
        $after = bcadd($before, $change, Quantity::SCALE);
        if (bccomp($after, '0', Quantity::SCALE) < 0) {
            throw new \InvalidArgumentException(sprintf(
                'Stok yetersiz: mevcut %s %s.',
                Quantity::format($before),
                $item->getUnit()->symbol(),
            ));
        }

        $item->applyQuantity($after);
        $note = null === $note || '' === trim($note) ? null : mb_substr(trim($note), 0, 255);
        $movement = new StockMovement($item, $type, $change, $before, $after, $user, $note, $this->clock->now());
        $this->em->persist($movement);
        $this->em->flush();

        return $movement;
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
        if (bccomp(ltrim($quantity, '-'), '99999999999', Quantity::SCALE) > 0) {
            throw new \InvalidArgumentException('Miktar çok büyük.');
        }
        if (!$item->getUnit()->allowsFraction() && !Quantity::isWhole($quantity)) {
            throw new \InvalidArgumentException(sprintf('%s cinsinden miktar küsuratlı olamaz.', $item->getUnit()->label()));
        }

        return $quantity;
    }
}
