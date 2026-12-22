<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Packages\Domain\PackageFileExists;
use OrillaCart\Packages\Domain\PackageNotFound;
use OrillaCart\Packages\Domain\PackageRuleViolation;
use OrillaCart\Shared\I18n\Translations;

/**
 * The one place where a rule of the extensions that refuses becomes a route's answer: its status, code and words.
 * Anything else thrown is the shop's to answer.
 */
final readonly class PackageRefusals
{
    public function __construct(private Translations $translations) {}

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
        } catch (PackageNotFound|PackageFileExists|PackageAlreadyInstalled|PackageRuleViolation $e) {
            [$status, $details] = match (true) {
                $e instanceof PackageNotFound => [404, []],
                $e instanceof PackageFileExists => [409, $e->details()],
                // Named, for the screen that asks whether to replace it.
                $e instanceof PackageAlreadyInstalled => [409, ['extension' => ['id' => $e->id, 'name' => $e->name]]],
                $e instanceof PackageRuleViolation => [422, []],
            };

            throw new Refused($this->translations->text($e->text), $status, $e->errorCode, $details);
        }
    }
}
