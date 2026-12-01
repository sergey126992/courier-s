<?php

declare(strict_types=1);

namespace App\Presentation\Form\Cabinet;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Форма создания заказа.
 *
 * @extends AbstractType<CreateOrderFormData>
 */
final class CreateOrderFormType extends AbstractType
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
            ->add('_idempotency_key', HiddenType::class, ['mapped' => false, 'data' => $options['idempotency_key']])
            ->add('pickupDistrict', TextType::class, ['label' => 'cabinet.create.pickup_district'])
            ->add('pickupStreet', TextType::class, ['label' => 'cabinet.create.pickup_street'])
            ->add('pickupHouse', TextType::class, ['label' => 'cabinet.create.pickup_house'])
            ->add('pickupLatitude', NumberType::class, ['scale' => 6, 'label' => 'cabinet.create.latitude'])
            ->add('pickupLongitude', NumberType::class, ['scale' => 6, 'label' => 'cabinet.create.longitude'])
            ->add('dropoffDistrict', TextType::class, ['label' => 'cabinet.create.dropoff_district'])
            ->add('dropoffStreet', TextType::class, ['label' => 'cabinet.create.dropoff_street'])
            ->add('dropoffHouse', TextType::class, ['label' => 'cabinet.create.dropoff_house'])
            ->add('dropoffLatitude', NumberType::class, ['scale' => 6, 'label' => 'cabinet.create.latitude'])
            ->add('dropoffLongitude', NumberType::class, ['scale' => 6, 'label' => 'cabinet.create.longitude'])
            ->add('weightGrams', IntegerType::class, ['label' => 'cabinet.create.weight'])
            ->add('lengthCm', IntegerType::class, ['label' => 'cabinet.create.length'])
            ->add('widthCm', IntegerType::class, ['label' => 'cabinet.create.width'])
            ->add('heightCm', IntegerType::class, ['label' => 'cabinet.create.height'])
            ->add('transport', ChoiceType::class, ['choices' => $transports, 'label' => 'cabinet.create.transport'])
            ->add('lightTransportKind', ChoiceType::class, ['choices' => $kinds, 'required' => false, 'placeholder' => 'cabinet.estimate.kind_any', 'label' => 'cabinet.create.light_kind'])
            ->add('isPaidParking', CheckboxType::class, ['required' => false, 'label' => 'cabinet.create.parking']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CreateOrderFormData::class,
            'idempotency_key' => '',
        ]);
    }
}
