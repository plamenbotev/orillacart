<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Security;

/**
 * A value that holds views already turned into plain data (JsonResponder::normalized()), and keeps the rights those
 * views needed (#[Shows]), so an answer made of it still names them (PLAN 1152).
 */
interface NamesShownRights
{
    /** @return list<string> */
    public function shownRights(): array;
}
