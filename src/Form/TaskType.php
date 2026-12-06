<?php

namespace App\Form;

use App\Entity\Task;
use App\Enum\Priority;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Görev formu. Statü alt görevlerden hesaplandığı için burada yok. */
final class TaskType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'label' => 'Görev başlığı',
                'empty_data' => '',
                'help' => 'Örnek: Şasi imalatı, Elektrik panosu',
            ])
            ->add('priority', EnumType::class, [
                'class' => Priority::class,
                'label' => 'Öncelik',
                'choice_label' => static fn (Priority $p) => $p->label(),
            ])
            ->add('dueDate', DateType::class, [
                'label' => 'Termin',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Açıklama',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Task::class]);
    }
}
