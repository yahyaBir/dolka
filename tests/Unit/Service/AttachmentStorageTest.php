<?php

namespace App\Tests\Unit\Service;

use App\Service\AttachmentStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class AttachmentStorageTest extends TestCase
{
    private const DIR = __DIR__.'/../../Fixtures/files/';

    private function upload(string $fixture, ?string $as = null, int $error = \UPLOAD_ERR_OK): UploadedFile
    {
        return new UploadedFile(self::DIR.$fixture, $as ?? $fixture, null, $error, true);
    }

    /** @return iterable<array{string}> */
    public static function allowed(): iterable
    {
        yield ['cizim.pdf'];
        yield ['teklif.docx'];
        yield ['liste.csv'];
        yield ['foto.png'];
    }

    #[DataProvider('allowed')]
    public function testAllowedTypesAccepted(string $fixture): void
    {
        self::assertNull(AttachmentStorage::validate($this->upload($fixture)));
    }

    public function testDisallowedExtensionRejected(): void
    {
        foreach (['virus.exe', 'logo.svg', 'sayfa.html'] as $name) {
            self::assertStringContainsString('izin verilmiyor', (string) AttachmentStorage::validate($this->upload('cizim.pdf', $name)), $name);
        }
    }

    public function testContentNotMatchingExtensionIsRejected(): void
    {
        self::assertStringContainsString('içeriği', (string) AttachmentStorage::validate($this->upload('sahte.pdf')));
    }

    public function testUploadTooLargeErrorHasClearMessage(): void
    {
        self::assertSame('Dosya çok büyük (en fazla 20 MB).', AttachmentStorage::validate($this->upload('cizim.pdf', null, \UPLOAD_ERR_INI_SIZE)));
    }
}
