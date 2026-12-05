<?php

namespace App\Form;

use App\Entity\MachineType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class MachineTypeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label' => 'Makine tipi adı',
            'empty_data' => '',
            'attr' => ['placeholder' => 'Örn. Rotary Line', 'maxlength' => 100],
        ]);

        // Yeni eklenen tip her zaman aktif; aktiflik yalnızca düzenlemede değişir.
        if ($options['with_active']) {
            $builder->add('active', CheckboxType::class, [
                'label' => 'Aktif',
                'required' => false,
                'help' => 'Pasif tipler yeni projelerde seçilemez, ama onları kullanan mevcut projelerde görünmeye devam eder.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => MachineType::class,
            'with_active' => true,
        ]);
        $resolver->setAllowedTypes('with_active', 'bool');
    }
}
