<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** The owner's choice whether the shop writes to them when an extension fails, and where. */
interface FailureMailSetting
{
    public function wanted(): bool;

    public function want(bool $wanted): void;

    /** The site's own address, where WordPress writes to whoever runs it. */
    public function address(): string;
}
