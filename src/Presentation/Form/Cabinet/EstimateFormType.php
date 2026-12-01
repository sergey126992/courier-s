<?php

declare(strict_types=1);

namespace App\Presentation\Form\Cabinet;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Форма расчёта стоимости и срока доставки.
 *
 * Все подписи — ключи переводов: шаблон печатает их через `|trans`.
 *
 * @extends AbstractType<EstimateFormData>
 */
final class EstimateFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $transports = [];

        foreach (TransportType::cases() as $type) {
            $transports['transport.'.$type->value] = $type->value;
        }

        $kinds = [];

        foreach (LightTransportKind::cases() as $kind) {
            $kinds['light_kind.'.$kind->value] = $kind->value;
        }

        $builder
            ->add('transport', ChoiceType::class, ['choices' => $transports, 'label' => 'cabinet.estimate.transport'])
            ->add('lightTransportKind', ChoiceType::class, ['choices' => $kinds, 'required' => false, 'placeholder' => 'cabinet.estimate.kind_any', 'label' => 'cabinet.estimate.light_kind'])
            ->add('distanceKm', NumberType::class, ['scale' => 1, 'html5' => true, 'label' => 'cabinet.estimate.distance'])
            ->add('weightGrams', IntegerType::class, ['label' => 'cabinet.estimate.weight'])
            ->add('lengthCm', IntegerType::class, ['label' => 'cabinet.estimate.length'])
            ->add('widthCm', IntegerType::class, ['label' => 'cabinet.estimate.width'])
            ->add('heightCm', IntegerType::class, ['label' => 'cabinet.estimate.height'])
            ->add('isPaidParking', CheckboxType::class, ['required' => false, 'label' => 'cabinet.estimate.parking']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EstimateFormData::class]);
    }
}
