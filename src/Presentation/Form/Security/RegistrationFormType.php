<?php

declare(strict_types=1);

namespace App\Presentation\Form\Security;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Форма регистрации отправителя.
 *
 * Проверки дублируют API-запрос намеренно: браузер и API — разные клиенты,
 * и каждый должен получать понятную ошибку рядом с полем.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class RegistrationFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'auth.field.name',
                'constraints' => [
                    new Assert\NotBlank(message: 'error.name.required'),
                    new Assert\Length(max: 120, maxMessage: 'error.name.length'),
                ],
            ])
            ->add('email', EmailType::class, [
                'label' => 'auth.field.email',
                'constraints' => [
                    new Assert\NotBlank(message: 'error.email.required'),
                    new Assert\Email(message: 'error.email.invalid'),
                    new Assert\Length(max: 180, maxMessage: 'error.email.length'),
                ],
            ])
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'mapped' => false,
                'first_options' => ['label' => 'auth.field.password'],
                'second_options' => ['label' => 'auth.field.password_repeat'],
                'invalid_message' => 'error.password.mismatch',
                'constraints' => [
                    new Assert\NotBlank(message: 'error.password.required'),
                    new Assert\Length(min: 8, max: 72, minMessage: 'error.password.length'),
                ],
            ])
            ->add('phone', TextType::class, [
                'label' => 'auth.field.phone',
                'required' => false,
                'constraints' => [
                    new Assert\Length(max: 32, maxMessage: 'error.phone.length'),
                ],
            ])
            ->add('company', TextType::class, [
                'label' => 'auth.field.company',
                'required' => false,
                'constraints' => [
                    new Assert\Length(max: 160, maxMessage: 'error.company.length'),
                ],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Данные формы — массив: отдельная модель для страницы не нужна.
        $resolver->setDefaults([
            'data_class' => null,
        ]);
    }
}
