<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Geography;

use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Geography\Exception\InvalidAddress;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Адрес: обязательные части и сравнение по значению.
 */
final class AddressTest extends TestCase
{
    #[Test]
    public function itTrimsPartsAndComparesByValue(): void
    {
        $address = new Address('  Хамовники ', ' Льва Толстого ', '16', new Coordinates(55.73, 37.58));

        self::assertSame('Хамовники', $address->district());
        self::assertSame('Льва Толстого', $address->street());
        self::assertSame('16', $address->house());
        self::assertTrue($address->equals(new Address('Хамовники', 'Льва Толстого', '16', new Coordinates(55.73, 37.58))));
        self::assertFalse($address->equals(new Address('Хамовники', 'Льва Толстого', '17', new Coordinates(55.73, 37.58))));
    }

    #[Test]
    public function itRejectsBlankPart(): void
    {
        $this->expectException(InvalidAddress::class);

        new Address('Хамовники', '   ', '16', new Coordinates(55.73, 37.58));
    }
}
