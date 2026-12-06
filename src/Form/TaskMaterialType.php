<?php

namespace App\Form;

use App\Entity\StockItem;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Enum\WorkStatus;
use App\Repository\StockItemRepository;
use App\Repository\SubTaskRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Görev malzemesi formu. Veri bir dizi (item, subTask, plannedQuantity, note); miktar metin olarak alınır
 * ve controller'da Quantity::fromInput ile çevrilir (Türkçe "12,5" kabul edilir).
 */
final class TaskMaterialType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Task $task */
        $task = $options['task'];
        /** @var StockItem|null $current */
        $current = $options['current_item'];

        $builder
            ->add('item', EntityType::class, [
                'class' => StockItem::class,
                'label' => 'Stok kartı',
                'placeholder' => 'Kart seçin',
                'choice_label' => static fn (StockItem $i) => sprintf('%s · %s (%s)', $i->getCode(), $i->getName(), $i->getUnit()->symbol()),
                'group_by' => static fn (StockItem $i) => $i->getCategory()->getName(),
                'query_builder' => static function (StockItemRepository $r) use ($current) {
                    $qb = $r->createQueryBuilder('i')->join('i.category', 'c')->addSelect('c')
                        ->orderBy('c.name')->addOrderBy('i.code');
                    // Pasif kart eklenemez; düzenlenen malzemenin kartı pasifleşmişse yine listede kalır.
                    null === $current
                        ? $qb->andWhere('i.active = true')
                        : $qb->andWhere('i.active = true OR i = :current')->setParameter('current', $current);

                    return $qb;
                },
            ])
            ->add('subTask', EntityType::class, [
                'class' => SubTask::class,
                'label' => 'Tüketecek alt görev',
                'placeholder' => 'Alt görev seçin',
                'choice_label' => 'title',
                'help' => 'Bu alt görev onaylanınca malzeme stoktan düşülür.',
                'query_builder' => static fn (SubTaskRepository $r) => $r->createQueryBuilder('s')
                    ->andWhere('s.task = :task')->setParameter('task', $task)
                    ->andWhere('s.status NOT IN (:closed)')->setParameter('closed', [WorkStatus::Done->value, WorkStatus::Cancelled->value])
                    ->orderBy('s.position')->addOrderBy('s.id'),
            ])
            ->add('plannedQuantity', TextType::class, [
                'label' => 'Planlanan miktar',
                'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
            ])
            ->add('note', TextType::class, [
                'label' => 'Not',
                'required' => false,
                'attr' => ['maxlength' => 255],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('task');
        $resolver->setAllowedTypes('task', Task::class);
        $resolver->setDefaults(['current_item' => null]);
    }
}
