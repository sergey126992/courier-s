<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper\Dispatch;

use App\Domain\Dispatch\CourierProfile;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierProfileRecord;

/**
 * Маппер «запись профиля курьера ↔ домен».
 */
final readonly class CourierProfileMapper
{
    public function toDomain(CourierProfileRecord $record): CourierProfile
    {
        $kind = $record->lightTransportKind();

        return new CourierProfile(
            $record->user()->id()->toRfc4122(),
            $record->user()->name(),
            TransportType::from($record->transportType()),
            null === $kind ? null : LightTransportKind::from($kind),
            $record->isActive(),
        );
    }
}
