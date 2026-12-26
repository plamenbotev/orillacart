<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** What a run of a handler may do besides what its extension was granted. */
final readonly class RunTerms
{
    /**
     * @param (\Closure(): void)|null $spending  asked before the run spends the extension's hour (mail, a call out, a write)
     * @param bool                    $onlyReads the run is one the shop was told only reads (a tool listed as reading, a
     *                                           GET route run as a tool): what changes the shop or reaches outside it
     *                                           refuses, as for a read-only key, so nothing runs unasked on the
     *                                           extension's word
     * @param int                     $items     how many items of a cart or an order it is asked about (Budget::about())
     * @param bool                    $takesPayment the run is a payment gateway's: what it calls out for is counted apart from
     *                                           what visitors' pages do (HourlyQuota)
     * @param list<string>            $secrets   the secrets it is handed besides the extension's own settings: those a
     *                                           gateway or courier declares, which the shop keeps
     */
    public function __construct(
        public ?\Closure $spending = null,
        public bool $onlyReads = false,
        public int $items = 0,
        public bool $takesPayment = false,
        public array $secrets = [],
    ) {}

    /** @param list<string> $secrets */
    public function hiding(array $secrets): self
    {
        return new self($this->spending, $this->onlyReads, $this->items, $this->takesPayment, $secrets);
    }
}
