<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\ButtonPiece;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Notifications\Domain\Layout\PicturePiece;
use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\OwnSites;
use Uri\WhatWg\Url;

/** Where what an add-on says in an email may lead, and its pictures be: the shop's own site, or one the add-on names. */
final class AddOnLinks
{
    /**
     * @param \Closure(): list<string> $sites the hosts the add-on names
     *
     * @throws EmailRuleViolation
     */
    public static function check(EmailLayout $layout, OwnSites $own, \Closure $sites): void
    {
        $addresses = array_merge([], ...array_map(EmailText::links(...), $layout->texts()));
        foreach ($layout->all() as $piece) {
            if ($piece instanceof ButtonPiece || $piece instanceof PicturePiece) {
                $addresses[] = $piece->leads?->place === '' ? $piece->leads->url : null;
            }
            if ($piece instanceof PicturePiece) {
                $addresses[] = $piece->source;
            }
        }
        self::checkAll(array_values(array_filter($addresses, \is_string(...))), $own, $sites);
    }

    /**
     * @param list<string>             $addresses
     * @param \Closure(): list<string> $sites
     *
     * @throws EmailRuleViolation
     */
    public static function checkAll(array $addresses, OwnSites $own, \Closure $sites): void
    {
        $allowed = new Addresses($own, $sites);
        foreach ($addresses as $address) {
            // Whole: an email has no page a path could be read against.
            if (Url::parse($address) === null || !$allowed->allows($address)) {
                throw new EmailRuleViolation('"%s" is not on the shop\'s site, nor on one the add-on names.', 'orillacart_email_address', values: [$address]);
            }
        }
    }
}
