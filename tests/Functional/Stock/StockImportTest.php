<?php

namespace App\Tests\Functional\Stock;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\StockItem;
use App\Entity\StockMovement;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Enum\MovementType;
use App\Enum\Unit;
use App\Tests\Support\DatabaseTestCase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Excel/CSV'den toplu stok kartı: şablon, önizleme, hepsi-ya-da-hiçbiri aktarım. */
final class StockImportTest extends DatabaseTestCase
{
    private User $depo;
    private Category $sheet;

    protected function setUp(): void
    {
        parent::setUp();
        $this->depo = $this->makeUser('depocu', User::ROLE_DEPO);
        $this->sheet = $this->makeCategory('Sac', 'SAC', [
            'Kalınlık' => [AttributeType::Number, 'mm', [], true],
            'Kalite' => [AttributeType::Choice, null, ['DKP', 'Paslanmaz']],
        ], Unit::Kilogram);
        $this->makeCategory('Bağlantı elemanı', 'BAG');
        $this->client->loginUser($this->depo);
    }

    /** @param list<list<mixed>> $rows ilk satır başlık */
    private function xlsx(array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'stok.xlsx', null, null, true);
    }

    private function csv(string $content, string $name = 'stok.csv'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function upload(UploadedFile $file): void
    {
        $this->client->request('GET', '/stok/ice-aktar');
        $token = $this->client->getCrawler()->selectButton('Önizle')->form()['_token']->getValue();
        // Özgün dosya adı (uzantı) korunsun diye doğrudan istek
        $this->client->request('POST', '/stok/ice-aktar/onizle', ['_token' => $token], ['file' => $file]);
    }

    /** @return list<StockItem> */
    private function items(): array
    {
        $this->em->clear();

        return $this->em->getRepository(StockItem::class)->findBy([], ['code' => 'ASC']);
    }

    public function testTemplateHasColumnsAndCategoryAttributes(): void
    {
        $this->client->request('GET', '/stok/ice-aktar/sablon.xlsx');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $this->client->getInternalResponse()->getContent());
        $header = IOFactory::load($path)->getSheet(0)->toArray()[0];
        self::assertSame(['Kategori', 'Ad', 'Birim'], array_slice($header, 0, 3));
        self::assertContains('Kalınlık (mm)', $header);
        self::assertContains('Kalite', $header);
    }

    public function testValidFileIsPreviewedThenImported(): void
    {
        $this->upload($this->xlsx([
            ['Kategori', 'Ad', 'Birim', 'Açılış miktarı', 'Kritik seviye', 'Marka', 'Kalınlık (mm)', 'Kalite'],
            ['Sac', 'DKP sac 2mm', null, 125.5, 20, 'Erdemir', 2, 'DKP'],
            ['sac', 'Paslanmaz sac 1mm', 'kg', '40,25', null, null, '1', 'Paslanmaz'],
            ['BAG', 'M8 cıvata', 'Adet', 500, 100, 'Erdemir', null, null],
            [null, null, null, null, null, null, null, null],
        ]));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[role="status"]', '3 kart aktarılmaya hazır');
        self::assertSelectorTextContains('[role="status"]', 'Yeni marka: Erdemir');
        self::assertSame([], $this->items(), 'önizleme kaydetmez');

        $this->client->submitForm('3 kartı aktar');
        self::assertResponseRedirects('/stok');

        $items = $this->items();
        self::assertSame(['BAG-0001', 'SAC-0001', 'SAC-0002'], array_map(static fn (StockItem $i) => $i->getCode(), $items));
        [$bolt, $dkp] = $items;
        self::assertSame('125.500', $dkp->getQuantity());
        self::assertSame(Unit::Kilogram, $dkp->getUnit(), 'boş birim = kategorinin birimi');
        self::assertSame('20.000', $dkp->getCriticalLevel());
        self::assertSame('Erdemir', $dkp->getBrand()?->getName());
        self::assertSame(['Kalınlık: 2 mm', 'Kalite: DKP'], array_map(static fn ($a) => $a['attribute']->getName().': '.$a['value'], $dkp->getFormattedAttributes()));
        self::assertSame(Unit::Piece, $bolt->getUnit());
        self::assertCount(1, $this->em->getRepository(Brand::class)->findAll(), 'aynı marka bir kez eklenir');

        $opening = $this->em->getRepository(StockMovement::class)->findBy(['type' => MovementType::Opening]);
        self::assertCount(3, $opening);
    }

    public function testAnyBadRowBlocksTheWholeImport(): void
    {
        $this->makeStockItem($this->sheet, 'Var olan sac', '1', $this->depo, static fn (StockItem $i) => $i->setAttributeValue($i->getCategory()->getAttributes()->first(), 2));

        $this->upload($this->xlsx([
            ['Kategori', 'Ad', 'Birim', 'Açılış miktarı', 'Kalınlık', 'Kalite'],
            ['Sac', 'İyi satır', null, 1, 2, 'DKP'],
            ['Profil', 'Kategorisi yok', null, 1, null, null],
            ['Sac', '', null, 1, 2, null],
            ['BAG', 'Yarım cıvata', 'Adet', '2,5', null, null],
            ['Sac', 'Kalitesiz', null, 1, 2, 'Galvaniz'],
            ['Sac', 'Kalınlıksız', null, 1, null, null],
            ['Sac', 'Var olan sac', null, 1, 2, null],
            ['BAG', 'Ölçülü cıvata', null, 1, 3, null],
        ]));
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('#import-errors', '7 satırda hata var');
        $errors = $this->client->getCrawler()->filter('#error-rows tr')->each(static fn ($tr) => preg_replace('/\s+/', ' ', trim($tr->text())));
        self::assertCount(7, $errors);
        self::assertStringContainsString('"Profil" kategorisi yok', $errors[0]);
        self::assertStringContainsString('Ad boş', $errors[1]);
        self::assertStringContainsString('küsuratlı olamaz', $errors[2]);
        self::assertStringContainsString('"Galvaniz" seçeneklerde yok', $errors[3]);
        self::assertStringContainsString('Kalınlık boş olamaz', $errors[4]);
        self::assertStringContainsString('zaten kart var', $errors[5]);
        self::assertStringContainsString('"Kalınlık" bu kategoride yok', $errors[6]);
        self::assertSelectorNotExists('button:contains("aktar")');
        self::assertCount(1, $this->items());
    }

    public function testUnknownColumnIsRejected(): void
    {
        $this->upload($this->xlsx([['Kategori', 'Ad', 'Renk'], ['Sac', 'X', 'Mavi']]));
        self::assertSelectorTextContains('#import-errors', 'Tanınmayan sütun: "Renk"');
    }

    public function testTurkishExcelCsvWithSemicolonsAndCp1254(): void
    {
        $csv = iconv('UTF-8', 'CP1254', "Kategori;Ad;Açılış miktarı;Kalınlık\r\nSac;Çelik sac 3mm;1.250,5;3\r\n");
        $this->upload($this->csv($csv));
        self::assertSelectorTextContains('[role="status"]', '1 kart aktarılmaya hazır');

        $this->client->submitForm('1 kartı aktar');
        $items = $this->items();
        self::assertSame('Çelik sac 3mm', $items[0]->getName());
        self::assertSame('1250.500', $items[0]->getQuantity());
    }

    public function testWorkerCannotImport(): void
    {
        $this->client->loginUser($this->makeUser('usta'));
        $this->client->request('GET', '/stok/ice-aktar');
        self::assertResponseStatusCodeSame(403);
    }
}
