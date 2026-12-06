<?php

namespace App\Form;

use App\Entity\CategoryAttribute;
use App\Enum\AttributeType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Kategorinin bir teknik özellik alanı (CategoryType içindeki koleksiyonun satırı). */
final class CategoryAttributeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Alan adı',
                'empty_data' => '',
                'attr' => ['placeholder' => 'Örn. Kalınlık', 'maxlength' => 60],
            ])
            ->add('type', EnumType::class, [
                'class' => AttributeType::class,
                'label' => 'Tür',
                'choice_label' => static fn (AttributeType $t) => $t->label(),
                'attr' => ['data-attribute-type-target' => 'type', 'data-action' => 'attribute-type#toggle'],
            ])
            ->add('unit', TextType::class, [
                'label' => 'Birim',
                'required' => false,
                'help' => 'Sayı alanlarında: mm, bar, V…',
                'attr' => ['maxlength' => 20],
            ])
            ->add('choicesText', TextareaType::class, [
                'label' => 'Seçenekler',
                'required' => false,
                'empty_data' => '',
                'help' => 'Seçim listesi için her satıra bir seçenek',
                'attr' => ['rows' => 4, 'placeholder' => "DKP\nPaslanmaz 304\nGalvaniz"],
            ])
            ->add('required', CheckboxType::class, [
                'label' => 'Zorunlu',
                'required' => false,
            ])
            // Sıra: formdaki satır sırası esas alınır; JS yeni satırlara sırayı yazar.
            ->add('position', HiddenType::class, [
                'empty_data' => '0',
                'attr' => ['data-collection-position' => ''],
            ])
        ;

        $builder->get('position')->addModelTransformer(new CallbackTransformer(
            static fn (?int $position) => (string) ($position ?? 0),
            static fn (?string $position) => max(0, (int) $position),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => CategoryAttribute::class]);
    }
}
