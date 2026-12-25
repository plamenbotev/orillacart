<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Recorder;

/**
 * What a loaded script runs with (Scripts::load): its budget and grant, the host it calls, a recording of the run,
 * and the check before it first spends. Made by a named constructor, then told what it adds, so no caller leaves
 * one input out by its place in a long list.
 */
final readonly class RunSetup
{
    /**
     * @param HostCatalog|null      $catalog  the host the run calls; the shop's when null, a test's fakes otherwise
     * @param Recorder|null         $recorder records the run from the debug build (design 71)
     * @param (\Closure(): void)|null $spending asked before the run's first call that spends or writes
     *                                          (Context::whenSpending)
     * @param bool                    $takesPayment the run is a payment gateway's (Context::$takesPayment)
     */
    private function __construct(
        public Budget $budget,
        public Grant $grant,
        public ?HostCatalog $catalog = null,
        public ?Recorder $recorder = null,
        public ?\Closure $spending = null,
        public bool $takesPayment = false,
    ) {}

    /** The shop's budget and nothing granted: a run that only reads what the script declares, or a check. */
    public static function plain(): self
    {
        return new self(new Budget(), new Grant());
    }

    /** A run with what the extension was granted, within the budget. */
    public static function granted(Grant $grant, Budget $budget = new Budget()): self
    {
        return new self($budget, $grant);
    }

    /** The same, within another budget and nothing granted: a test of the language's limits. */
    public static function within(Budget $budget): self
    {
        return new self($budget, new Grant());
    }

    /** The same, calling this host instead of the shop's (a test's stand-ins, a read-only request's). */
    public function calling(?HostCatalog $catalog): self
    {
        return new self($this->budget, $this->grant, $catalog, $this->recorder, $this->spending, $this->takesPayment);
    }

    /** The same, from the debug build, recorded. */
    public function recordedBy(?Recorder $recorder): self
    {
        return new self($this->budget, $this->grant, $this->catalog, $recorder, $this->spending, $this->takesPayment);
    }

    /** @param (\Closure(): void)|null $spending */
    public function spendingChecked(?\Closure $spending): self
    {
        return new self($this->budget, $this->grant, $this->catalog, $this->recorder, $spending, $this->takesPayment);
    }

    public function takingPayment(bool $takesPayment): self
    {
        return new self($this->budget, $this->grant, $this->catalog, $this->recorder, $this->spending, $takesPayment);
    }
}
