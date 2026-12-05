<?php

namespace App\Form;

use App\Entity\User;
use App\Enum\Department;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

final class UserType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $isNew = $options['is_new'];

        $builder
            ->add('fullName', TextType::class, ['label' => 'Ad soyad', 'empty_data' => ''])
            ->add('username', TextType::class, [
                'label' => 'Kullanıcı adı',
                'empty_data' => '',
                'help' => 'Girişte kullanılır. Örnek: ahmet.yilmaz (Türkçe harfler otomatik sadeleşir)',
                'attr' => ['autocapitalize' => 'off', 'autocomplete' => 'off'],
            ])
            ->add('department', EnumType::class, [
                'class' => Department::class,
                'label' => 'Departman',
                'required' => false,
                'placeholder' => 'Seçilmedi',
                'choice_label' => static fn (Department $d) => $d->label(),
            ])
            ->add('primaryRole', ChoiceType::class, [
                'label' => 'Yetki',
                'choices' => User::ROLE_CHOICES,
                'expanded' => true,
                'help' => 'Çalışan kendi işlerini ilerletir. Depo sorumlusu stokları yönetir. Yönetici her şeyi yapar.',
            ])
            ->add('phone', TelType::class, ['label' => 'Telefon', 'required' => false])
            ->add('active', CheckboxType::class, [
                'label' => 'Hesap aktif',
                'required' => false,
                'help' => 'Pasif kullanıcılar giriş yapamaz, geçmiş kayıtları korunur.',
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'required' => $isNew,
                'first_options' => [
                    'label' => $isNew ? 'Şifre' : 'Yeni şifre',
                    'help' => $isNew ? 'En az 6 karakter.' : 'Değiştirmek istemiyorsanız boş bırakın.',
                    'attr' => ['autocomplete' => 'new-password'],
                ],
                'second_options' => ['label' => 'Şifre (tekrar)', 'attr' => ['autocomplete' => 'new-password']],
                'invalid_message' => 'Şifreler eşleşmiyor.',
                'constraints' => array_filter([
                    $isNew ? new NotBlank(message: 'Şifre boş olamaz.') : null,
                    new Length(min: 6, minMessage: 'Şifre en az {{ limit }} karakter olmalı.', max: 4096),
                ]),
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'is_new' => false,
        ]);
        $resolver->setAllowedTypes('is_new', 'bool');
    }
}
