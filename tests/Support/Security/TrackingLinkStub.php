<?php

declare(strict_types=1);

namespace App\Tests\Support\Security;

use App\Domain\Security\Subject\TrackingLinkSubject;

/**
 * Ссылка отслеживания-заглушка с управляемой подписью.
 */
final readonly class TrackingLinkStub implements TrackingLinkSubject
{
    public function __construct(
        private string $trackingCode,
        private bool $signatureValid,
    ) {
    }

    public function trackingCode(): string
    {
        return $this->trackingCode;
    }

    public function hasValidSignature(): bool
    {
        return $this->signatureValid;
    }
}
