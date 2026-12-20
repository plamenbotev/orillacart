<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Output;

use OrillaCart\Shared\Security\NamesShownRights;

/**
 * A view as the answer's JSON holds it (JsonResponder::normalized()), with the rights the view needed (#[Shows]):
 * an answer written as given (JsonResponder::exact()) that holds it names them, as one ok() makes does (PLAN 1152).
 */
final readonly class NormalizedView implements \JsonSerializable, NamesShownRights
{
    /**
     * @param list<string> $rights
     */
    public function __construct(
        private mixed $data,
        private array $rights,
    ) {}

    public function jsonSerialize(): mixed
    {
        return $this->data;
    }

    public function shownRights(): array
    {
        return $this->rights;
    }
}
