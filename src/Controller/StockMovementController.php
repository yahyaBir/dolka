<?php

namespace App\Controller;

use App\Entity\StockItem;
use App\Entity\User;
use App\Enum\MovementType;
use App\Service\StockService;
use App\Util\Quantity;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Depocunun elle yaptığı stok hareketleri: giriş, çıkış, düzeltme.
 * Düzeltmede doğru miktar yazılır, fark hareket olarak kaydedilir.
 */
#[IsGranted(User::ROLE_DEPO)]
final class StockMovementController extends AbstractController
{
    /** URL'deki tür => [hareket türü, sayfa başlığı, düğme] */
    private const KINDS = [
        'giris' => [MovementType::In, 'Stok girişi', 'Girişi kaydet'],
        'cikis' => [MovementType::Out, 'Stok çıkışı', 'Çıkışı kaydet'],
        'duzeltme' => [MovementType::Adjustment, 'Stok düzeltme', 'Düzeltmeyi kaydet'],
    ];

    #[Route('/stok/{code}/hareket/{kind}', name: 'app_stock_movement', requirements: ['code' => StockItemController::CODE, 'kind' => 'giris|cikis|duzeltme'], methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        #[MapEntity(mapping: ['code' => 'code'], message: 'Stok kartı bulunamadı.')] StockItem $item,
        string $kind,
        StockService $stock,
        #[CurrentUser] User $user,
    ): Response {
        [$type, $title, $button] = self::KINDS[$kind];
        $values = ['quantity' => '', 'note' => ''];
        $error = null;

        if ($request->isMethod('POST')) {
            $values = [
                'quantity' => trim((string) $request->request->get('quantity')),
                'note' => trim((string) $request->request->get('note')),
            ];
            if (!$this->isCsrfTokenValid('stock_movement', (string) $request->request->get('_token'))) {
                $error = 'Oturum süresi dolmuş olabilir, formu tekrar gönderin.';
            } elseif (!$item->isActive()) {
                $error = 'Pasif karta hareket girilemez; önce kartı aktif yapın.';
            } else {
                $error = $this->apply($stock, $item, $type, $values, $user, $kind);
                if (null === $error) {
                    $this->addFlash('success', sprintf('%s kaydedildi: %s → %s %s.', $type->label(), $item->getCode(), Quantity::format($item->getQuantity()), $item->getUnit()->symbol()));

                    return $this->redirectToRoute('app_stock_show', ['code' => $item->getCode()], Response::HTTP_SEE_OTHER);
                }
            }
        }

        return $this->render('stock/movement/new.html.twig', [
            'item' => $item,
            'kind' => $kind,
            'title' => $title,
            'button' => $button,
            'values' => $values,
            'error' => $error,
        ], new Response(null, null === $error ? 200 : 422));
    }

    /** @param array{quantity: string, note: string} $values Hata mesajı veya başarıda null. */
    private function apply(StockService $stock, StockItem $item, MovementType $type, array $values, User $user, string $kind): ?string
    {
        $quantity = Quantity::fromInput($values['quantity']);
        if (null === $quantity) {
            return 'Geçerli bir miktar yazın (en fazla 3 ondalık hane).';
        }
        if ('duzeltme' === $kind) {
            if ('' === $values['note']) {
                return 'Düzeltmenin sebebini not olarak yazın.';
            }
            $change = bcsub($quantity, $item->getQuantity(), Quantity::SCALE);
            if (0 === bccomp($change, '0', Quantity::SCALE)) {
                return 'Yazdığınız miktar mevcut miktarla aynı; düzeltme gerekmiyor.';
            }
        } else {
            if (bccomp($quantity, '0', Quantity::SCALE) <= 0) {
                return 'Miktar sıfırdan büyük olmalı.';
            }
            $change = 'cikis' === $kind ? bcmul($quantity, '-1', Quantity::SCALE) : $quantity;
        }

        try {
            $stock->change($item, $type, $change, $user, '' === $values['note'] ? null : $values['note']);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
