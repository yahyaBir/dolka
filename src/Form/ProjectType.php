<?php

namespace App\Form;

use App\Entity\MachineType;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\ProjectStatus;
use App\Repository\MachineTypeRepository;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ProjectType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Project|null $project */
        $project = $builder->getData();
        $currentType = $project?->getMachineType();
        $currentManager = $project?->getManager();

        $builder
            ->add('name', TextType::class, [
                'label' => 'Proje adı',
                'empty_data' => '',
                'help' => 'Örnek: 12 kafalı rotary dolum hattı',
            ])
            ->add('customer', TextType::class, ['label' => 'Müşteri', 'required' => false])
            ->add('machineType', EntityType::class, [
                'class' => MachineType::class,
                'label' => 'Makine tipi',
                'required' => false,
                'placeholder' => 'Seçilmedi',
                'choice_label' => 'name',
                // Aktif tipler + projenin mevcut (pasif olsa bile) tipi
                'query_builder' => static fn (MachineTypeRepository $r) => $r->createSelectableQueryBuilder($currentType),
            ])
            ->add('manager', EntityType::class, [
                'class' => User::class,
                'label' => 'Proje sorumlusu',
                'required' => false,
                'placeholder' => 'Seçilmedi',
                'choice_label' => 'fullName',
                'query_builder' => static fn (UserRepository $r) => $r->createAssignableQueryBuilder($currentManager),
            ])
            ->add('startDate', DateType::class, [
                'label' => 'Başlangıç',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
            ])
            ->add('dueDate', DateType::class, [
                'label' => 'Termin',
                'required' => false,
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'help' => 'Makinenin müşteriye teslim tarihi.',
            ])
            ->add('description', TextareaType::class, [
                'label' => 'Açıklama',
                'required' => false,
                'attr' => ['rows' => 4],
            ])
        ;

        // Yeni projede: seçilen makine tipinin şablonu varsa işleri ondan kur (şablonlu tip yoksa seçenek hiç görünmez).
        if ($options['is_new'] && [] !== $options['template_types']) {
            $builder->add('fromTemplate', CheckboxType::class, [
                'label' => 'Makine tipinin şablonundaki görev ve malzemeleri ekle',
                'mapped' => false,
                'required' => false,
                'data' => true,
                'help' => 'Şablonu olan tipler: '.implode(', ', $options['template_types']).'. Kişiler ve tarihler sonra atanır.',
            ]);
        }

        if (!$options['is_new']) {
            $builder->add('status', EnumType::class, [
                'class' => ProjectStatus::class,
                'label' => 'Proje durumu',
                'choice_label' => static fn (ProjectStatus $s) => $s->label(),
                'help' => 'İlk iş başladığında proje otomatik olarak "Üretimde" olur.',
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Project::class,
            'is_new' => false,
            'template_types' => [],
        ]);
        $resolver->setAllowedTypes('is_new', 'bool');
        $resolver->setAllowedTypes('template_types', 'string[]');
    }
}
