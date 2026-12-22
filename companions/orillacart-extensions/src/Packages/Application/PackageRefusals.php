<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Rest\Refused;
use OrillaCartExtensions\Scripting\Domain\Refusal;

/**
 * The one place where a rule of the extensions that refuses becomes a route's answer: its status and code, its words in the site's
 * language, and what it says besides.
 * Anything else thrown is the shop's to answer.
 */
final readonly class PackageRefusals
{
    public function __construct(private SiteWords $words) {}

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     *
     * @throws Refused
     */
    public function around(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (Refusal $e) {
            throw new Refused($this->words->text($e->template, $e->values), $e->status, $e->errorCode, $e->details);
        }
    }
}
