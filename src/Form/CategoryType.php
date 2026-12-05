<?php

namespace App\Form;

use App\Entity\Category;
use App\Enum\Unit;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Kategori adı',
                'empty_data' => '',
                'attr' => ['placeholder' => 'Örn. Sac', 'maxlength' => 80],
            ])
            ->add('prefix', TextType::class, [
                'label' => 'Kısaltma',
                'empty_data' => '',
                // Kartı olan kategoride kısaltma kilitli: devre dışı alan gönderilse bile yok sayılır.
                'disabled' => $options['prefix_locked'],
                'help' => $options['prefix_locked']
                    ? 'Bu kategoride stok kartı olduğu için kısaltma değiştirilemez.'
                    : 'Stok kodlarının başı: SAC → SAC-0001. 2–5 harf; Türkçe harfler sadeleşir.',
                'attr' => ['placeholder' => 'Örn. SAC', 'maxlength' => 5, 'autocapitalize' => 'characters', 'autocomplete' => 'off', 'class' => 'uppercase'],
            ])
            ->add('defaultUnit', EnumType::class, [
                'class' => Unit::class,
                'label' => 'Varsayılan birim',
                'choice_label' => static fn (Unit $u) => $u->label(),
                'help' => 'Bu kategoride yeni stok kartı açılırken önerilir.',
            ])
            ->add('description', TextType::class, [
                'label' => 'Açıklama',
                'required' => false,
                'attr' => ['maxlength' => 255],
            ])
            ->add('attributes', CollectionType::class, [
                'label' => false,
                'entry_type' => CategoryAttributeType::class,
                'entry_options' => ['label' => false],
                'allow_add' => true,
                'allow_delete' => true,
                'by_reference' => false,
                'prototype' => true,
                'error_bubbling' => false,
            ])
        ;

        if ($options['with_active']) {
            $builder->add('active', CheckboxType::class, [
                'label' => 'Aktif',
                'required' => false,
                'help' => 'Pasif kategoride yeni stok kartı açılamaz; mevcut kartlar ve kodları korunur.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Category::class,
            'with_active' => true,
            'prefix_locked' => false,
        ]);
        $resolver->setAllowedTypes('with_active', 'bool');
        $resolver->setAllowedTypes('prefix_locked', 'bool');
    }
}
