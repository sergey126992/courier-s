<?php

declare(strict_types=1);

namespace App\Presentation\Form\Cabinet;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Форма редактирования профиля.
 *
 * @extends AbstractType<ProfileFormData>
 */
final class ProfileFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, ['label' => 'cabinet.profile.name'])
            ->add('phone', TextType::class, ['required' => false, 'label' => 'cabinet.profile.phone'])
            ->add('company', TextType::class, ['required' => false, 'label' => 'cabinet.profile.company']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ProfileFormData::class]);
    }
}
