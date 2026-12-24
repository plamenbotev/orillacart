<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

/** The other sites a manager agreed an extension shows and links to: `needs: { embed: ["host"] }`. */
interface AgreedSites
{
    /** @return list<string> hosts, in lower case; none for an extension that is not enabled */
    public function embeds(string $extension): array;
}
