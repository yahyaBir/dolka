<?php

namespace App\Service;

use App\Entity\Category;
use App\Entity\StockCount;
use App\Entity\StockCountLine;
use App\Entity\StockItem;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\CountStatus;
use App\Enum\MovementType;
use App\Util\Quantity;
use Doctrine\DBAL\LockMode;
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
     * $shown: sayfa açıldığında kutularda görünen değerler. Verilirse yalnızca kullanıcının değiştirdiği
     * satırlar işlenir; böylece aynı sayımı başka telefondan giren birinin kaydı eski sayfayla ezilmez.
     * Geçersiz değerler kaydedilmez, satır id => hata mesajı olarak döner.
     *
     * @param array<int|string, string>      $values
     * @param array<int|string, string>|null $shown
     *
     * @return array<int, string>
     */
    public function record(StockCount $count, array $values, User $user, ?array $shown = null): array
    {
        return $this->whileOpen($count, function () use ($count, $values, $user, $shown): array {
            $errors = [];
            $now = $this->clock->now();
            foreach ($count->getLines() as $line) {
                $id = $line->getId();
                if (!array_key_exists($id, $values)) {
                    continue;
                }
                $input = trim($values[$id]);
                if (null !== $shown && array_key_exists($id, $shown) && $input === trim($shown[$id])) {
                    continue; // Kullanıcı bu satıra dokunmadı.
                }
                if ('' === $input) {
                    $line->record(null, $user, $now);
                    continue;
                }
                $quantity = Quantity::fromInput($input);
                $unit = $line->getItem()->getUnit();
                if (null === $quantity || bccomp($quantity, '0', Quantity::SCALE) < 0) {
                    $errors[$id] = 'Geçerli bir miktar yazın.';
                } elseif (bccomp($quantity, StockService::MAX_QUANTITY, Quantity::SCALE) > 0) {
                    $errors[$id] = 'Miktar çok büyük.';
                } elseif (!$unit->allowsFraction() && !Quantity::isWhole($quantity)) {
                    $errors[$id] = sprintf('%s cinsinden küsurat olamaz.', $unit->label());
                } elseif ($quantity !== $line->getCountedQuantity()) {
                    $line->record($quantity, $user, $now);
                }
            }
            $this->em->flush();

            return $errors;
        });
    }

    /**
     * Sayılan her satırın farkını "Sayım farkı" hareketiyle stoğa işler. Sayılmayan kartlara dokunulmaz.
     * Hepsi tek işlemde: biri başarısız olursa hiçbiri işlenmez.
     */
    public function complete(StockCount $count, User $user): int
    {
        $movements = [];
        try {
            return $this->whileOpen($count, function () use ($count, $user, &$movements): int {
                if (0 === $count->countedLines()) {
                    throw new \InvalidArgumentException('Henüz hiçbir kart sayılmadı.');
                }
                foreach ($count->getLines() as $line) {
                    if (!$line->hasDifference()) {
                        continue;
                    }
                    try {
                        $movements[] = $this->stock->change($line->getItem(), MovementType::Count, (string) $line->getDifference(), $user, sprintf('Sayım #%d', $count->getId()));
                    } catch (\InvalidArgumentException $e) {
                        throw new \InvalidArgumentException(sprintf('%s: %s Kartı yeniden sayıp tekrar deneyin.', $line->getItem()->getCode(), $e->getMessage()), 0, $e);
                    }
                }
                $count->close(CountStatus::Completed, $user, $this->clock->now());
                $this->em->flush();

                return \count($movements);
            });
        } catch (\Throwable $e) {
            $this->forgetRolledBack($count, $movements);
            throw $e;
        }
    }

    public function cancel(StockCount $count, User $user): void
    {
        $this->whileOpen($count, function () use ($count, $user): void {
            $count->close(CountStatus::Cancelled, $user, $this->clock->now());
            $this->em->flush();
        });
    }

    /**
     * İşi tek işlemde, sayım satırı kilitliyken ve sayımın hâlâ açık olduğu veritabanından
     * yeniden okunarak yapar. Çift dokunma veya iki kişinin aynı anda onaylaması farkları
     * iki kez işleyemez: ikinci istek kilidi bekler, sonra sayımı kapalı bulur.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    private function whileOpen(StockCount $count, callable $work): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $this->em->lock($count, LockMode::PESSIMISTIC_WRITE);
            $this->em->refresh($count);
            if (!$count->isOpen()) {
                throw new \InvalidArgumentException('Bu sayım kapanmış; değişiklik yapılamaz.');
            }
            $result = $work();
            $connection->commit();

            return $result;
        } catch (\Throwable $e) {
            $connection->rollBack();
            throw $e;
        }
    }

    /**
     * Geri alınan işlemden bellekte kalanları temizler: kaydedilmemiş hareketler ayrılır,
     * sayım ve kart miktarları veritabanıyla eşitlenir. Kendi hatası asıl hatayı gizlemez.
     *
     * @param list<StockMovement> $movements
     */
    private function forgetRolledBack(StockCount $count, array $movements): void
    {
        if (!$this->em->isOpen()) {
            return;
        }
        try {
            foreach ($movements as $movement) {
                $this->em->detach($movement);
            }
            $this->em->refresh($count);
            foreach ($count->getLines() as $line) {
                $this->em->refresh($line->getItem());
            }
        } catch (\Throwable) {
            // Asıl hata yukarıya iletilir.
        }
    }
}
