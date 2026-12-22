<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Companion;

/**
 * A plugin that says it is a companion, which the core does not load: the admin is told why (CompanionPlugins).
 * The message, in English, is for the log and for whoever builds the companion; the admin reads the refusal in words.
 */
final class CompanionRefused extends \RuntimeException
{
    public function __construct(
        public readonly string $companion,
        public readonly Refusal $refusal,
        string $detail,
        public readonly ?string $version = null,
        public readonly ?string $core = null,
    ) {
        parent::__construct(\sprintf('The OrillaCart companion "%s" is not loaded: %s', $companion, $detail));
    }
}
