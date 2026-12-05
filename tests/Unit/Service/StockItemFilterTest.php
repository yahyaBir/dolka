<?php

namespace App\Tests\Unit\Service;

use App\Entity\Category;
use App\Entity\CategoryAttribute;
use App\Entity\StockItem;
use App\Entity\User;
use App\Enum\AttributeType;
use App\Service\StockItemFilter;
use PHPUnit\Framework\TestCase;

/** Teknik özelliklere göre süzme (sayı aralığı, seçim, metin) veritabanından bağımsız çalışır. */
final class StockItemFilterTest extends TestCase
{
    private Category $category;
    private CategoryAttribute $thickness;
    private CategoryAttribute $grade;
    private CategoryAttribute $note;
    private StockItemFilter $filter;

    protected function setUp(): void
    {
        $this->filter = new StockItemFilter();
        $this->category = new Category('Sac', 'SAC');
        $this->thickness = $this->attribute('Kalınlık', AttributeType::Number, 1)->setUnit('mm');
        $this->grade = $this->attribute('Kalite', AttributeType::Choice, 2)->setChoices(['DKP', 'Paslanmaz 304']);
        $this->note = $this->attribute('Yüzey', AttributeType::Text, 3);
    }

    private function attribute(string $name, AttributeType $type, int $id): CategoryAttribute
    {
        $a = new CategoryAttribute($name, $type);
        (new \ReflectionProperty(CategoryAttribute::class, 'id'))->setValue($a, $id);
        $this->category->addAttribute($a);

        return $a;
    }

    private function item(string $name, ?string $thickness = null, ?string $grade = null, ?string $surface = null): StockItem
    {
        $item = (new StockItem($this->category, new User()))->setName($name);
        $item->setAttributeValue($this->thickness, $thickness);
        $item->setAttributeValue($this->grade, $grade);
        $item->setAttributeValue($this->note, $surface);

        return $item;
    }

    /** @param StockItem[] $items @return list<string> */
    private function names(array $items): array
    {
        return array_map(static fn (StockItem $i) => $i->getName(), $items);
    }

    /** @return StockItem[] */
    private function stock(): array
    {
        return [
            $this->item('1 mm', '1', 'DKP', 'Yağlı'),
            $this->item('2 mm', '2', 'DKP', 'Galvaniz kaplı'),
            $this->item('2,5 mm', '2,5', 'Paslanmaz 304', 'Fırçalı'),
            $this->item('10 mm', '10', 'Paslanmaz 304'),
            $this->item('Ölçüsüz'),
        ];
    }

    public function testNumberRangeIsInclusiveAndAcceptsTurkishDecimals(): void
    {
        $result = $this->filter->filter($this->stock(), $this->category, ['1' => ['min' => '2', 'max' => '2,5']]);
        self::assertSame(['2 mm', '2,5 mm'], $this->names($result));
    }

    public function testNumbersAreComparedAsDecimalsNotStrings(): void
    {
        // "10" < "2" olarak dizgi karşılaştırılsaydı 10 mm elenirdi
        $result = $this->filter->filter($this->stock(), $this->category, ['1' => ['min' => '2.1']]);
        self::assertSame(['2,5 mm', '10 mm'], $this->names($result));

        $result = $this->filter->filter($this->stock(), $this->category, ['1' => ['max' => '1,999']]);
        self::assertSame(['1 mm'], $this->names($result));
    }

    public function testChoiceMatchesExactly(): void
    {
        $result = $this->filter->filter($this->stock(), $this->category, ['2' => 'Paslanmaz 304']);
        self::assertSame(['2,5 mm', '10 mm'], $this->names($result));
    }

    public function testTextContainsIgnoresCaseTurkishStyle(): void
    {
        $result = $this->filter->filter($this->stock(), $this->category, ['3' => 'GALVANİZ']);
        self::assertSame(['2 mm'], $this->names($result));

        $result = $this->filter->filter($this->stock(), $this->category, ['3' => 'fırç']);
        self::assertSame(['2,5 mm'], $this->names($result));
    }

    public function testCriteriaAreCombined(): void
    {
        $result = $this->filter->filter($this->stock(), $this->category, ['1' => ['min' => '2'], '2' => 'DKP']);
        self::assertSame(['2 mm'], $this->names($result));
    }

    public function testItemsWithoutValueAreExcludedOnlyWhenThatAttributeIsFiltered(): void
    {
        self::assertCount(5, $this->filter->filter($this->stock(), $this->category, []));
        self::assertNotContains('Ölçüsüz', $this->names($this->filter->filter($this->stock(), $this->category, ['1' => ['min' => '0']])));
    }

    public function testInvalidOrUnknownInputIsIgnored(): void
    {
        $criteria = $this->filter->criteria($this->category, [
            '1' => ['min' => 'abc', 'max' => ''],  // geçersiz sayı
            '2' => 'Alüminyum',                     // listede olmayan seçenek
            '3' => '   ',                           // boş metin
            '99' => 'x',                            // kategoride olmayan alan
        ]);
        self::assertSame([], $criteria);
        self::assertCount(5, $this->filter->apply($this->stock(), $criteria));

        // Yapı bozuk girişler hata vermez
        self::assertSame([], $this->filter->criteria($this->category, ['1' => '5', '2' => ['x'], '3' => ['y']]));
    }

    public function testCriteriaAreNormalised(): void
    {
        $criteria = $this->filter->criteria($this->category, ['1' => ['min' => '2,5'], '2' => ' DKP ']);
        self::assertCount(2, $criteria);
        self::assertSame($this->thickness, $criteria[0]['attribute']);
        self::assertSame(['2.500', null], [$criteria[0]['min'], $criteria[0]['max']]);
        self::assertSame('DKP', $criteria[1]['value']);
    }
}
