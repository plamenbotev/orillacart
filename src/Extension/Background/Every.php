<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Background;

/**
 * On a public method of a class given to Registry::add(), one that takes no argument: runs once in each period, in the
 * shop's queue and tried again as a Job is. The shop looks once an hour what is due. Since version 40.
 *
 *     #[Every(Interval::Daily)]
 *     public function tidy(): void { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final readonly class Every
{
    public function __construct(public Interval $interval) {}
}
