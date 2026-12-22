<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

/** The reference to the shop's REST API (docs/rest-api.md, bin/rest-docs), for agents that call the shop. */
interface RestReference
{
    public function markdown(): string;
}
