<?php

namespace App\Form;

use App\Entity\SubTask;
use App\Entity\User;
use App\Enum\Department;
use App\Repository\UserRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Alt görev formu. Statü yalnızca işlem düğmeleriyle değişir, burada yok. */
final class SubTaskType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var SubTask|null $subTask */
        $subTask = $builder->getData();
        $currentAssignee = $subTask?->getAssignee();

        $builder
            ->add('title', TextType::class, [
                'label' => 'Alt görev başlığı',
                'empty_data' => '',
                'help' => 'Tek kişinin yapacağı iş. Örnek: Nozul tornalama',
            ])
            ->add('assignee', EntityType::class, [
                'class' => User::class,
                'label' => 'Sorumlu',
                'required' => false,
                'placeholder' => 'Atanmadı',
                'choice_label' => 'fullName',
                // Aktif kullanıcılar + mevcut sorumlu (pasifleşmiş olsa bile)
                'query_builder' => static function (UserRepository $r) use ($currentAssignee) {
                    $qb = $r->createQueryBuilder('u')->andWhere('u.active = true')->orderBy('u.fullName', 'ASC');
                    if (null !== $currentAssignee?->getId()) {
                        $qb->orWhere('u.id = :current')->setParameter('current', $currentAssignee->getId());
                    }

                    return $qb;
                },
            ])
            ->add('department', EnumType::class, [
                'class' => Department::class,
                'label' => 'Departman',
                'required' => false,
                'placeholder' => 'Sorumlunun departmanı',
                'choice_label' => static fn (Department $d) => $d->label(),
                'help' => 'Boş bırakılırsa sorumlunun departmanı kullanılır.',
            ])
            ->add('estimatedHours', NumberType::class, [
                'label' => 'Tahmini süre (saat)',
                'required' => false,
                'scale' => 1,
                'html5' => true,
                'attr' => ['min' => 0, 'step' => '0.5', 'inputmode' => 'decimal'],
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

        if (!$options['is_new']) {
            $builder->add('position', IntegerType::class, [
                'label' => 'Sıra',
                'help' => 'Görev içindeki sırası (küçük olan önce).',
                'attr' => ['min' => 0, 'inputmode' => 'numeric'],
            ]);
        }

        // Departman boşsa sorumlunun departmanını varsay
        $builder->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
            $sub = $event->getData();
            if ($sub instanceof SubTask && null === $sub->getDepartment() && null !== $dept = $sub->getAssignee()?->getDepartment()) {
                $sub->setDepartment($dept);
            }
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SubTask::class,
            'is_new' => false,
        ]);
        $resolver->setAllowedTypes('is_new', 'bool');
    }
}
