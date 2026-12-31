<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Catalog;

/** A product's safety details, as its page shows them: marketplaces and feeds ask for them too. Since version 73. */
final readonly class SafetySummary
{
    /**
     * @param int|null     $makerId       who made it: named on the product, else by its brand, its category or the shop
     * @param int|null     $responsibleId who answers for it in the EU
     * @param string|null  $exemption     why the EU's rules do not cover it, such as "food"; null when they do
     * @param string       $warnings      as plain text, in the language of the request
     * @param list<string> $files         addresses of its instructions, PDF files
     */
    public function __construct(
        public ?int $makerId,
        public ?int $responsibleId,
        public ?string $exemption,
        public string $warnings,
        public array $files,
    ) {}
}
