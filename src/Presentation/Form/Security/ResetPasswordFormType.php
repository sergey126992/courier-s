<?php

declare(strict_types=1);

namespace App\Presentation\Form\Security;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Форма установки нового пароля.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class ResetPasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'first_options' => ['label' => 'auth.field.password'],
            'second_options' => ['label' => 'auth.field.password_repeat'],
            'invalid_message' => 'error.password.mismatch',
            'constraints' => [
                new Assert\NotBlank(message: 'error.password.required'),
                new Assert\Length(min: 8, max: 72, minMessage: 'error.password.length'),
            ],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null]);
    }
}
