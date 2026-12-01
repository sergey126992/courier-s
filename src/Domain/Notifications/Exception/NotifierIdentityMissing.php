<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exception;

use App\Domain\Exception\DomainException;

/**
 * У сущности нет числового псевдоидентификатора для сервиса оповещений.
 *
 * Событие в этом случае не публикуется, но и не теряется: строка журнала
 * остаётся с ошибкой, пока псевдоидентификатор не появится. Сообщение
 * не содержит персональных данных — только вид сущности.
 */
final class NotifierIdentityMissing extends DomainException
{
    public static function forEntity(string $entity): self
    {
        return new self(
            \sprintf('Для сущности «%s» нет числового псевдоидентификатора; событие остаётся в журнале.', $entity),
            'NOTIFIER_IDENTITY_MISSING',
        );
    }
}
