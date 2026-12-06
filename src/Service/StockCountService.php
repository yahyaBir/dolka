<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\StockCount;
use App\Entity\StockCountLine;
use App\Entity\StockItem;
use App\Entity\User;
use App\Enum\CountStatus;
use App\Enum\MovementType;
use App\Util\Quantity;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Stok sayımının yaşam döngüsü: başlat → miktarları gir → onayla (farklar stoğa işlenir) veya iptal. */
final class StockCountService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockService $stock,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Kapsamdaki (kategori veya tüm depo) aktif kartlarla yeni sayım. */
    public function open(User $user, ?Category $category = null, ?string $note = null): StockCount
    {
        $criteria = ['active' => true] + (null !== $category ? ['category' => $category] : []);
        $items = $this->em->getRepository(StockItem::class)->findBy($criteria, ['code' => 'ASC']);
        if ([] === $items) {
            throw new \InvalidArgumentException('Bu kapsamda sayılacak aktif stok kartı yok.');
        }

        $count = new StockCount($user, $this->clock->now(), $category, $note);
        foreach ($items as $item) {
            new StockCountLine($count, $item);
        }
        $this->em->persist($count);
        $this->em->flush();

        return $count;
    }

    /**
     * Sayılan miktarları kaydeder. $values: satır id => kullanıcı metni ("12,5"); boş metin sayımı geri alır.
     * Geçersiz değerler kaydedilmez, satır id => hata mesajı olarak döner.
     *
     * @param array<int|string, string> $values
     *
     * @return array<int, string>
     */
    public function record(StockCount $count, array $values, User $user): array
    {
        $this->assertOpen($count);
        $errors = [];
        $now = $this->clock->now();
        foreach ($count->getLines() as $line) {
            if (!array_key_exists($line->getId(), $values)) {
                continue;
            }
            $input = trim($values[$line->getId()]);
            if ('' === $input) {
                $line->record(null, $user, $now);
                continue;
            }
            $quantity = Quantity::fromInput($input);
            $unit = $line->getItem()->getUnit();
            if (null === $quantity || bccomp($quantity, '0', Quantity::SCALE) < 0) {
                $errors[$line->getId()] = 'Geçerli bir miktar yazın.';
            } elseif (!$unit->allowsFraction() && !Quantity::isWhole($quantity)) {
                $errors[$line->getId()] = sprintf('%s cinsinden küsurat olamaz.', $unit->label());
            } elseif ($quantity !== $line->getCountedQuantity()) {
                $line->record($quantity, $user, $now);
            }
        }
        $this->em->flush();

        return $errors;
    }

    /**
     * Sayılan her satırın farkını "Sayım farkı" hareketiyle stoğa işler. Sayılmayan kartlara dokunulmaz.
     * Hepsi tek işlemde: biri başarısız olursa hiçbiri işlenmez.
     */
    public function complete(StockCount $count, User $user): int
    {
        $this->assertOpen($count);
        if (0 === $count->countedLines()) {
            throw new \InvalidArgumentException('Henüz hiçbir kart sayılmadı.');
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $applied = 0;
            foreach ($count->getLines() as $line) {
                if (!$line->hasDifference()) {
                    continue;
                }
                try {
                    $this->stock->change($line->getItem(), MovementType::Count, (string) $line->getDifference(), $user, sprintf('Sayım #%d', $count->getId()));
                } catch (\InvalidArgumentException $e) {
                    throw new \InvalidArgumentException(sprintf('%s: %s Kartı yeniden sayıp tekrar deneyin.', $line->getItem()->getCode(), $e->getMessage()), 0, $e);
                }
                ++$applied;
            }
            $count->close(CountStatus::Completed, $user, $this->clock->now());
            $this->em->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();
            // Bellekteki kart miktarları ve sayım durumu veritabanıyla eşitlenir.
            $this->em->refresh($count);
            foreach ($count->getLines() as $line) {
                $this->em->refresh($line->getItem());
            }
            throw $e;
        }

        return $applied;
    }

    public function cancel(StockCount $count, User $user): void
    {
        $this->assertOpen($count);
        $count->close(CountStatus::Cancelled, $user, $this->clock->now());
        $this->em->flush();
    }

    private function assertOpen(StockCount $count): void
    {
        if (!$count->isOpen()) {
            throw new \InvalidArgumentException('Bu sayım kapanmış; değişiklik yapılamaz.');
        }
    }
}
