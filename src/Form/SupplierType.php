<?php

namespace App\Form;

use App\Entity\Supplier;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class SupplierType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Firma adı',
                'empty_data' => '',
                'attr' => ['placeholder' => 'Örn. Özkan Hırdavat', 'maxlength' => 120],
            ])
            ->add('contactName', TextType::class, [
                'label' => 'Yetkili',
                'required' => false,
                'attr' => ['maxlength' => 80],
            ])
            ->add('phone', TelType::class, [
                'label' => 'Telefon',
                'required' => false,
                'attr' => ['inputmode' => 'tel', 'autocomplete' => 'tel', 'maxlength' => 30],
            ])
            ->add('email', EmailType::class, [
                'label' => 'E-posta',
                'required' => false,
                'attr' => ['autocomplete' => 'email', 'autocapitalize' => 'off', 'maxlength' => 120],
            ])
            ->add('notes', TextareaType::class, [
                'label' => 'Notlar',
                'required' => false,
                'help' => 'Ödeme şartı, teslim süresi, çalışılan ürünler…',
                'attr' => ['rows' => 4],
            ])
        ;

        if ($options['with_active']) {
            $builder->add('active', CheckboxType::class, [
                'label' => 'Aktif',
                'required' => false,
                'help' => 'Pasif tedarikçiler yeni stok kartlarında seçilemez, mevcut kartlarda görünmeye devam eder.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Supplier::class,
            'with_active' => true,
        ]);
        $resolver->setAllowedTypes('with_active', 'bool');
    }
}
