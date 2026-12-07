<?php

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

/** Üretimdeki Türkçe hata sayfası (test ortamı debug açık çalıştığı için şablon doğrudan işlenir). */
final class ErrorPageTest extends KernelTestCase
{
    /** @return iterable<string, array{int, string}> */
    public static function codes(): iterable
    {
        yield '403' => [403, 'Bu sayfaya erişiminiz yok'];
        yield '404' => [404, 'Sayfa bulunamadı'];
        yield '413' => [413, 'Dosya çok büyük'];
        yield '500' => [500, 'Bir şeyler ters gitti'];
    }

    #[DataProvider('codes')]
    public function testErrorPageIsTurkishAndLeaksNothing(int $code, string $title): void
    {
        self::bootKernel();
        self::getContainer()->get(RequestStack::class)->push(Request::create('/olmayan'));

        $html = self::getContainer()->get(Environment::class)->render('@Twig/Exception/error.html.twig', [
            'status_code' => $code,
            'status_text' => 'x',
            'exception' => new \RuntimeException('gizli ayrıntı'),
        ]);

        self::assertStringContainsString('<title>'.$title.' · Dolka</title>', $html);
        self::assertStringContainsString('Ana sayfaya dön', $html);
        self::assertStringNotContainsString('gizli ayrıntı', $html);
        self::assertStringNotContainsString('id="sidebar"', $html);
    }
}
