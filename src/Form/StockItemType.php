<?php

namespace App\Form;

use App\Entity\Brand;
use App\Entity\Category;
use App\Entity\StockItem;
use App\Entity\Supplier;
use App\Enum\AttributeType;
use App\Enum\Currency;
use App\Enum\Unit;
use App\Form\DataTransformer\DecimalTransformer;
use App\Repository\BrandRepository;
use App\Repository\SupplierRepository;
use App\Util\Quantity;
use Psr\Clock\ClockInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Stok kartı formu. Kategori sabittir (seçeneklerden gelir); teknik özellik alanları kategoriye göre
 * "attr_<id>" adıyla eklenir. Miktar burada değişmez: yeni kartta yalnızca açılış miktarı girilir
 * (StockService yazar), sonrası stok hareketleriyle.
 */
final class StockItemType extends AbstractType
{
    private const INVALID_NUMBER = 'Geçerli bir sayı yazın.';

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Category $category */
        $category = $options['category'];
        /** @var StockItem|null $item */
        $item = $builder->getData();
        $currentBrand = $item?->getBrand();
        $currentSupplier = $item?->getSupplier();

        $builder
            ->add('name', TextType::class, [
                'label' => 'Malzeme adı',
                'empty_data' => '',
                'help' => 'Örnek: DKP sac 2 mm, Festo silindir Ø32×100',
            ])
            ->add('unit', EnumType::class, [
                'class' => Unit::class,
                'label' => 'Birim',
                'choice_label' => static fn (Unit $u) => $u->label(),
            ])
        ;

        if ($options['is_new']) {
            $builder->add('openingQuantity', TextType::class, [
                'label' => 'Açılış miktarı',
                'mapped' => false,
                'required' => false,
                'empty_data' => '0',
                'attr' => ['inputmode' => 'decimal', 'placeholder' => '0', 'autocomplete' => 'off'],
                'help' => 'Şu an depoda olan miktar. Sonraki değişiklikler giriş/çıkış ve sayımla yapılır.',
            ]);
        }

        $builder
            ->add('criticalLevel', TextType::class, [
                'label' => 'Kritik seviye',
                'required' => false,
                'invalid_message' => self::INVALID_NUMBER,
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
                'help' => 'Miktar bu seviyeye inince kart "Kritik" olarak işaretlenir. Boş bırakılırsa uyarı verilmez.',
            ])
            ->add('brand', EntityType::class, [
                'class' => Brand::class,
                'label' => 'Marka',
                'required' => false,
                'placeholder' => 'Seçilmedi',
                'choice_label' => 'name',
                'query_builder' => static fn (BrandRepository $r) => $r->createSelectableQueryBuilder($currentBrand),
            ])
            ->add('supplier', EntityType::class, [
                'class' => Supplier::class,
                'label' => 'Tedarikçi',
                'required' => false,
                'placeholder' => 'Seçilmedi',
                'choice_label' => 'name',
                'query_builder' => static fn (SupplierRepository $r) => $r->createSelectableQueryBuilder($currentSupplier),
            ])
            ->add('partNumber', TextType::class, [
                'label' => 'Üretici parça no',
                'required' => false,
                'help' => 'Katalogdaki sipariş kodu. Örnek: DSBC-32-100-PPVA-N3',
            ])
            ->add('location', TextType::class, [
                'label' => 'Depodaki yeri',
                'required' => false,
                'help' => 'Raf / göz. Örnek: A-3',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Açıklama',
                'required' => false,
                'attr' => ['rows' => 3],
            ])
        ;
        $builder->get('criticalLevel')->addModelTransformer(new DecimalTransformer());

        foreach ($category->getAttributes() as $attribute) {
            $name = 'attr_'.$attribute->getId();
            $value = $item?->getAttributeValue($attribute);
            $common = [
                'label' => $attribute->getName(),
                'mapped' => false,
                'required' => $attribute->isRequired(),
                'data' => $value,
            ];

            match ($attribute->getType()) {
                AttributeType::Number => $builder->add($name, TextType::class, $common + [
                    'invalid_message' => self::INVALID_NUMBER,
                    'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
                    'help' => $attribute->getUnit() ? 'Birim: '.$attribute->getUnit() : null,
                ]),
                AttributeType::Text => $builder->add($name, TextType::class, $common),
                AttributeType::Choice => $builder->add($name, ChoiceType::class, $common + [
                    'choices' => $this->choicesFor($attribute->getChoices(), $value),
                    'placeholder' => 'Seçilmedi',
                ]),
            };
            if (AttributeType::Number === $attribute->getType()) {
                $builder->get($name)->addModelTransformer(new DecimalTransformer());
            }
        }

        if ($options['show_price']) {
            $builder
                ->add('unitPrice', TextType::class, [
                    'label' => 'Son alış fiyatı (birim)',
                    'mapped' => false,
                    'required' => false,
                    'data' => $item?->getUnitPrice(),
                    'invalid_message' => self::INVALID_NUMBER,
                    'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
                    'help' => 'Yalnızca depo sorumlusu ve yönetici görür.',
                ])
                ->add('currency', EnumType::class, [
                    'class' => Currency::class,
                    'label' => 'Para birimi',
                    'mapped' => false,
                    'data' => $item?->getCurrency() ?? Currency::Try,
                    'choice_label' => static fn (Currency $c) => $c->symbol().' '.$c->value,
                ])
            ;
            $builder->get('unitPrice')->addModelTransformer(new DecimalTransformer(2));
        }

        if (!$options['is_new']) {
            $builder->add('active', CheckboxType::class, [
                'label' => 'Aktif',
                'required' => false,
                'help' => 'Kullanılmayan malzemeyi pasif yapın; geçmişi korunur, listede varsayılan olarak görünmez.',
            ]);
        }

        // Eşlenmemiş alanları (teknik özellikler, fiyat) doğrulamadan ÖNCE karta yaz: zorunlu alan
        // kontrolü StockItem::validate() içinde "attr_<id>" yolunda yapılır.
        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($category, $options): void {
            $form = $event->getForm();
            $item = $form->getData();
            if (!$item instanceof StockItem) {
                return;
            }

            foreach ($category->getAttributes() as $attribute) {
                $field = $form->get('attr_'.$attribute->getId());
                if ($field->isSynchronized()) {
                    $item->setAttributeValue($attribute, $field->getData());
                }
            }

            if ($options['show_price'] && $form->get('unitPrice')->isSynchronized()) {
                $price = $form->get('unitPrice')->getData();
                $currency = $form->get('currency')->getData() ?? Currency::Try;
                // Yalnızca gerçekten değiştiyse yaz: StockItem::setPrice() ham DB değeriyle ("100" / "100.00")
                // karşılaştırdığından aynı fiyat bile güncelleme tarihini yenileyebiliyor.
                if ($price !== $item->getUnitPrice() || $currency !== $item->getCurrency()) {
                    $item->setPrice($price, $currency, $this->clock->now());
                }
            }

            // Küsuratlı miktar varken bölünemeyen birime geçilemez (12,5 adet olmasın).
            if (!$item->getUnit()->allowsFraction() && !Quantity::isWhole($item->getQuantity())) {
                $form->get('unit')->addError(new FormError(sprintf(
                    'Mevcut miktar küsuratlı olduğu için birim "%s" olamaz.',
                    $item->getUnit()->label(),
                )));
            }
        }, 10);
    }

    /**
     * Seçenekler + (artık listede olmasa bile) kartın mevcut değeri: düzenlemede değer kaybolmasın.
     *
     * @param list<string> $choices
     *
     * @return array<string, string>
     */
    private function choicesFor(array $choices, ?string $current): array
    {
        if (null !== $current && !in_array($current, $choices, true)) {
            $choices[] = $current;
        }

        return array_combine($choices, $choices);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => StockItem::class,
            'is_new' => false,
            'show_price' => false,
        ]);
        $resolver->setRequired('category');
        $resolver->setAllowedTypes('category', Category::class);
        $resolver->setAllowedTypes('is_new', 'bool');
        $resolver->setAllowedTypes('show_price', 'bool');
    }
}
