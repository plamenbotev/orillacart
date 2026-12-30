<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Notifications;

/**
 * The shop's email, for add-ons writing to customers or the shop (API 22): the message goes in the shop's own
 * email layout, from the shop's address, in the reader's language where you say it (else the site's), as every email of the shop's does.
 */
interface Emails
{
    /**
     * @param string      $html    the body: paragraphs, lists, links and tables; scripts and the like are taken out
     * @param string|null $replyTo where an answer goes, when not to the shop
     * @param string|null $language the reader's, as a WordPress locale ("de_DE", an order's `language`): what the shop's layout says is in
     *                             it; the subject and the body are yours to write in it (Shop::inLanguage). Null for the
     *                             site's. Since version 61
     *
     * @return bool whether the mail system accepted it
     */
    public function send(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): bool;

    /**
     * Refuses what send() would, and sends nothing: for a preview or a trial run. Since version 42.
     *
     * @throws \InvalidArgumentException for an address that is none, a subject of no or too many characters, or too long a body,
     *                                   or a language that is no locale
     */
    public function check(string $to, string $subject, string $html, ?string $replyTo = null, ?string $language = null): void;

    /**
     * What a part says in an email, as HTML in the shop's look and by the rules of an add-on's part: for a preview, or
     * a test, of one the shop need not have. Since version 48.
     *
     * @throws \InvalidArgumentException for a piece that breaks a rule, saying which: in an email the part is left out whole
     */
    public function drawn(EmailPart $part, ShownEmail $email): string;
}
