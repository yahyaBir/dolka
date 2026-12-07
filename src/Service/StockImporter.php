<?php

namespace App\Service;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\StockItem;
use App\Entity\Supplier;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Enum\Currency;
use App\Enum\Unit;
use App\Util\Quantity;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use Psr\Clock\ClockInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Excel (.xlsx) ya da CSV'den toplu stok kartı. İlk satır başlıktır; sütun adları COLUMNS'taki Türkçe adlar ve
 * kategori ölçü alanlarının adlarıdır (sondaki "(mm)" gibi birim yok sayılır). Kurallar elle eklemeyle aynıdır.
 * Tek satır bile hatalıysa hiçbiri aktarılmaz: önce read() ile önizlenir, sonra import() ile tek işlemde yazılır.
 * Kategori önceden tanımlı olmalı; marka ve tedarikçi yoksa oluşturulur.
 */
final class StockImporter
{
    public const MAX_ROWS = 2000;

    /** Sütun anahtarı => başlık. Zorunlular: kategori, ad. */
    public const COLUMNS = [
        'category' => 'Kategori',
        'name' => 'Ad',
        'unit' => 'Birim',
        'quantity' => 'Açılış miktarı',
        'critical' => 'Kritik seviye',
        'brand' => 'Marka',
        'supplier' => 'Tedarikçi',
        'partNumber' => 'Üretici parça no',
        'location' => 'Raf / konum',
        'price' => 'Birim fiyat',
        'currency' => 'Para birimi',
        'description' => 'Açıklama',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StockService $stock,
        private readonly ValidatorInterface $validator,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Dosyayı okuyup her satırı kart taslağına çevirir (kaydetmez).
     *
     * @return array{rows: list<array{line: int, item: StockItem, quantity: string, errors: list<string>}>, errors: list<string>, newBrands: list<string>, newSuppliers: list<string>}
     */
    public function read(string $path, string $extension, User $by): array
    {
        $result = ['rows' => [], 'errors' => [], 'newBrands' => [], 'newSuppliers' => []];
        try {
            $table = $this->table($path, strtolower($extension));
        } catch (\Throwable) {
            $result['errors'][] = 'Dosya okunamadı. Excel (.xlsx) ya da CSV olarak kaydedip tekrar deneyin.';

            return $result;
        }

        $header = array_shift($table) ?? [];
        $categories = $this->categories();
        $lookup = self::lookup($categories);
        $attributeNames = [];
        foreach ($categories as $category) {
            foreach ($category->getAttributes() as $attribute) {
                $attributeNames[self::key($attribute->getName())] = true;
            }
        }

        // Başlık → sütun numarası
        $columns = [];
        $known = array_flip(array_map(self::key(...), self::COLUMNS));
        foreach ($header as $index => $title) {
            $k = self::key((string) $title);
            if ('' === $k) {
                continue;
            }
            if (isset($known[$k]) || isset($attributeNames[$k])) {
                $columns[$k] = $index;
            } else {
                $result['errors'][] = sprintf('Tanınmayan sütun: "%s". Şablondaki sütun adlarını kullanın.', trim((string) $title));
            }
        }
        foreach (['category', 'name'] as $required) {
            if (!isset($columns[self::key(self::COLUMNS[$required])])) {
                $result['errors'][] = sprintf('"%s" sütunu yok.', self::COLUMNS[$required]);
            }
        }
        if ([] !== $result['errors']) {
            return $result;
        }

        $table = array_filter($table, static fn (array $row) => [] !== array_filter($row, static fn ($v) => null !== $v && '' !== trim((string) $v)));
        if ([] === $table) {
            $result['errors'][] = 'Dosyada başlık dışında satır yok.';

            return $result;
        }
        if (count($table) > self::MAX_ROWS) {
            $result['errors'][] = sprintf('Tek seferde en fazla %d satır aktarılabilir; dosyayı bölün.', self::MAX_ROWS);

            return $result;
        }

        $brands = $this->byName(Brand::class);
        $suppliers = $this->byName(Supplier::class);
        $seen = $this->existingNames();

        foreach ($table as $index => $raw) {
            $cell = static function (string $key) use ($raw, $columns): ?string {
                $i = $columns[self::key(self::COLUMNS[$key] ?? $key)] ?? null;
                $v = null === $i ? null : ($raw[$i] ?? null);
                if (is_float($v)) {
                    $v = rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
                }

                return null === $v || '' === trim((string) $v) ? null : trim((string) $v);
            };
            $errors = [];

            $category = $lookup[self::key((string) $cell('category'))] ?? null;
            if (null === $category) {
                $errors[] = null === $cell('category') ? 'Kategori boş.' : sprintf('"%s" kategorisi yok (önce Kategoriler sayfasından ekleyin).', $cell('category'));
                $category = new Category('?', 'XXX');
            }

            $item = new StockItem($category, $by);
            $item->setName((string) $cell('name'));
            if ('' === $item->getName()) {
                $errors[] = 'Ad boş.';
            }

            $unit = $category->getDefaultUnit();
            if (null !== $cell('unit')) {
                $unit = self::unit($cell('unit'));
                if (null === $unit) {
                    $errors[] = sprintf('Birim "%s" tanınmadı (Adet, Kilogram, Metre…).', $cell('unit'));
                    $unit = $category->getDefaultUnit();
                }
            }
            $item->setUnit($unit);

            $quantity = Quantity::fromInput($cell('quantity') ?? '0');
            if (null === $quantity || bccomp($quantity, '0', Quantity::SCALE) < 0) {
                $errors[] = sprintf('Açılış miktarı "%s" geçersiz.', $cell('quantity'));
                $quantity = '0';
            } elseif (!$unit->allowsFraction() && !Quantity::isWhole($quantity)) {
                $errors[] = sprintf('%s birimi küsuratlı olamaz (%s).', $unit->label(), $cell('quantity'));
            }

            if (null !== $cell('critical')) {
                $critical = Quantity::fromInput($cell('critical'));
                null === $critical ? $errors[] = sprintf('Kritik seviye "%s" geçersiz.', $cell('critical')) : $item->setCriticalLevel($critical);
            }

            if (null !== $name = $cell('brand')) {
                $brand = $brands[self::key($name)] ??= $this->newNamed(Brand::class, $name, $result['newBrands']);
                $item->setBrand($brand);
            }
            if (null !== $name = $cell('supplier')) {
                $supplier = $suppliers[self::key($name)] ??= $this->newNamed(Supplier::class, $name, $result['newSuppliers']);
                $item->setSupplier($supplier);
            }
            $item->setPartNumber($cell('partNumber'))->setLocation($cell('location'))->setDescription($cell('description'));

            if (null !== $cell('price')) {
                $price = Quantity::fromInput($cell('price'), 2);
                $currency = null === $cell('currency') ? Currency::Try : Currency::tryFrom(mb_strtoupper(str_replace(['₺', 'TL'], 'TRY', $cell('currency'))));
                if (null === $price) {
                    $errors[] = sprintf('Birim fiyat "%s" geçersiz.', $cell('price'));
                } elseif (null === $currency) {
                    $errors[] = sprintf('Para birimi "%s" tanınmadı (TRY, USD, EUR).', $cell('currency'));
                } else {
                    $item->setPrice($price, $currency, $this->clock->now());
                }
            }

            // Ölçü alanları: yalnızca bu kategorinin alanları; başka kategorinin sütunu doluysa hata.
            $own = [];
            foreach ($category->getAttributes() as $attribute) {
                $own[self::key($attribute->getName())] = $attribute;
            }
            foreach ($attributeNames as $k => $_) {
                $value = null === ($columns[$k] ?? null) ? null : $cell($k);
                if (null === $value) {
                    continue;
                }
                $attribute = $own[$k] ?? null;
                if (null === $attribute) {
                    $errors[] = sprintf('"%s" bu kategoride yok; hücreyi boş bırakın.', self::titleOf($k, $header));
                    continue;
                }
                if (null !== $error = self::attributeError($attribute, $value)) {
                    $errors[] = $error;
                    continue;
                }
                $item->setAttributeValue($attribute, AttributeType::Number === $attribute->getType() ? Quantity::fromInput($value) : $value);
            }

            if ('' !== $item->getName() && null !== $category->getId()) {
                $nameKey = $category->getId().'|'.self::key($item->getName());
                if (isset($seen[$nameKey])) {
                    $errors[] = sprintf('"%s" adıyla bu kategoride %s.', $item->getName(), true === $seen[$nameKey] ? 'zaten kart var' : 'dosyada iki satır var');
                }
                $seen[$nameKey] ??= false;
            }

            foreach ($this->validator->validate($item) as $violation) {
                $errors[] = (string) $violation->getMessage();
            }

            $result['rows'][] = ['line' => $index + 2, 'item' => $item, 'quantity' => $quantity, 'errors' => array_values(array_unique($errors))];
        }

        return $result;
    }

    /**
     * Hatasız okunmuş satırları tek işlemde kaydeder.
     *
     * @param list<array{line: int, item: StockItem, quantity: string, errors: list<string>}> $rows
     */
    public function import(array $rows, User $by): int
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            foreach ($rows as $row) {
                $brand = $row['item']->getBrand();
                if (null !== $brand && null === $brand->getId()) {
                    $this->em->persist($brand);
                }
                $supplier = $row['item']->getSupplier();
                if (null !== $supplier && null === $supplier->getId()) {
                    $this->em->persist($supplier);
                }
                $this->stock->create($row['item'], $row['quantity'], $by);
            }
            $this->em->flush();
            $connection->commit();
        } catch (\Throwable $e) {
            $connection->rollBack();

            throw $e;
        }

        return count($rows);
    }

    /** İndirilecek boş şablon: standart sütunlar + tüm kategorilerin ölçü alanları; ikinci sayfada kategori listesi. */
    public function template(): Spreadsheet
    {
        $book = new Spreadsheet();
        $sheet = $book->getActiveSheet()->setTitle('Stok kartları');
        $headers = array_values(self::COLUMNS);
        $categories = $this->categories();
        foreach ($categories as $category) {
            foreach ($category->getAttributes() as $attribute) {
                $title = $attribute->getName().($attribute->getUnit() ? ' ('.$attribute->getUnit().')' : '');
                if (!in_array(self::key($title), array_map(self::key(...), $headers), true)) {
                    $headers[] = $title;
                }
            }
        }
        $sheet->fromArray($headers);
        $last = $sheet->getHighestColumn();
        $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
        $sheet->getStyle('A1:B1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E6EAFF');
        foreach (range(1, count($headers)) as $i) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        $info = $book->createSheet()->setTitle('Kategoriler');
        $info->fromArray(['Kategori', 'Kod öneki', 'Varsayılan birim', 'Ölçü alanları (bu kategoride doldurulacak sütunlar)']);
        $r = 2;
        foreach ($categories as $category) {
            $attributes = array_map(
                static fn (CategoryAttribute $a) => $a->getName().($a->isRequired() ? ' *' : '').(AttributeType::Choice === $a->getType() ? ' ['.implode(' / ', $a->getChoices()).']' : ''),
                $category->getAttributes()->toArray(),
            );
            $info->fromArray([$category->getName(), $category->getPrefix(), $category->getDefaultUnit()->label(), implode(', ', $attributes)], null, 'A'.$r++);
        }
        $info->fromArray(['', '', '', ''], null, 'A'.$r++);
        $info->fromArray(['Birimler: '.implode(', ', array_map(static fn (Unit $u) => $u->label(), Unit::cases())).' · Para birimi: TRY, USD, EUR · * zorunlu alan'], null, 'A'.$r);
        $info->getStyle('A1:D1')->getFont()->setBold(true);
        foreach (['A', 'B', 'C', 'D'] as $c) {
            $info->getColumnDimension($c)->setAutoSize(true);
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /** @return list<list<mixed>> */
    private function table(string $path, string $extension): array
    {
        if ('csv' === $extension || 'txt' === $extension) {
            $text = (string) file_get_contents($path);
            $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
            if (!mb_check_encoding($text, 'UTF-8')) {
                // Türkçe Excel CSV'yi Windows-1254 ile kaydeder.
                $text = (string) iconv('CP1254', 'UTF-8//IGNORE', $text);
            }
            $firstLine = strtok($text, "\n") ?: '';
            $delimiter = ';';
            foreach ([';', ',', "\t"] as $candidate) {
                if (substr_count($firstLine, $candidate) > substr_count($firstLine, $delimiter)) {
                    $delimiter = $candidate;
                }
            }
            $utf8 = tempnam(sys_get_temp_dir(), 'csv');
            file_put_contents($utf8, $text);
            try {
                $reader = (new Csv())->setDelimiter($delimiter)->setInputEncoding('UTF-8');
                $sheet = $reader->load($utf8)->getActiveSheet();
            } finally {
                @unlink($utf8);
            }
        } else {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($path)->getSheet(0);
        }

        return $sheet->toArray(null, true, false, false);
    }

    /** @return list<Category> aktif kategoriler */
    private function categories(): array
    {
        return $this->em->getRepository(Category::class)->findBy(['active' => true], ['name' => 'ASC']);
    }

    /**
     * @param list<Category> $categories
     *
     * @return array<string, Category> ada göre, sonra kod önekine göre ("Sac" ya da "SAC")
     */
    private static function lookup(array $categories): array
    {
        $map = [];
        foreach ($categories as $category) {
            $map[self::key($category->getName())] = $category;
        }
        foreach ($categories as $category) {
            $map[self::key($category->getPrefix())] ??= $category;
        }

        return $map;
    }

    /** @return array<string, true> "kategoriId|ad" → zaten var */
    private function existingNames(): array
    {
        $rows = $this->em->createQuery('SELECT IDENTITY(i.category) AS c, i.name AS n FROM '.StockItem::class.' i')->getArrayResult();
        $map = [];
        foreach ($rows as $row) {
            $map[$row['c'].'|'.self::key($row['n'])] = true;
        }

        return $map;
    }

    /**
     * @param class-string<Brand|Supplier> $class
     *
     * @return array<string, Brand|Supplier>
     */
    private function byName(string $class): array
    {
        $map = [];
        foreach ($this->em->getRepository($class)->findAll() as $entity) {
            $map[self::key($entity->getName())] = $entity;
        }

        return $map;
    }

    /**
     * @param class-string<Brand|Supplier> $class
     * @param list<string>                 $created
     */
    private function newNamed(string $class, string $name, array &$created): Brand|Supplier
    {
        $created[] = $name;

        return new $class($name);
    }

    private static function attributeError(CategoryAttribute $attribute, string $value): ?string
    {
        return match ($attribute->getType()) {
            AttributeType::Number => null === Quantity::fromInput($value) ? sprintf('%s sayı olmalı ("%s").', $attribute->getName(), $value) : null,
            AttributeType::Choice => in_array($value, $attribute->getChoices(), true) ? null
                : sprintf('%s için "%s" seçeneklerde yok (%s).', $attribute->getName(), $value, implode(', ', $attribute->getChoices())),
            default => mb_strlen($value) > 100 ? sprintf('%s en fazla 100 karakter.', $attribute->getName()) : null,
        };
    }

    private static function unit(string $value): ?Unit
    {
        $k = self::key($value);
        foreach (Unit::cases() as $unit) {
            if (in_array($k, [self::key($unit->value), self::key($unit->label()), self::key($unit->symbol())], true)) {
                return $unit;
            }
        }

        return null;
    }

    /** @param list<mixed> $header */
    private static function titleOf(string $key, array $header): string
    {
        foreach ($header as $title) {
            if (self::key((string) $title) === $key) {
                return trim((string) $title);
            }
        }

        return $key;
    }

    /** Karşılaştırma anahtarı: Türkçe küçük harf, boşluklar tek, sondaki "(birim)" yok. */
    private static function key(string $s): string
    {
        $s = preg_replace('/\s*\([^)]*\)\s*$/u', '', trim($s));
        $s = mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $s));

        return (string) preg_replace('/\s+/u', ' ', $s);
    }
}
