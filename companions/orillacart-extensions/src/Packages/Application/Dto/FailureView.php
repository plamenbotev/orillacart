<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

use OrillaCartExtensions\Packages\Domain\FailedFunction;

/** A function that failed lately, as the admin and the tools see it. Why it failed is in the extension's runs. */
final readonly class FailureView
{
    public function __construct(public string $what, public int $times, public string $firstAt, public string $lastAt) {}

    public static function of(FailedFunction $failed): self
    {
        return new self($failed->what, $failed->times, $failed->firstAt->format(\DATE_ATOM), $failed->lastAt->format(\DATE_ATOM));
    }
}
