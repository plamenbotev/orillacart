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
     * A copy whose send() and sendOwn() check the newsletter before each delivery attempt. Since version 73.
     * Outside a transaction they return false for a non-subscriber. In one, true means queued. If the reader is
     * no longer subscribed when the job runs, the shop drops the email and queues $ifSkipped, if given.
     *
     * @param string|null    $ifSkipped an add-on job (Background\Job)
     * @param list<int|null> $arguments up to 16 ids for that job, in order
     */
    public function forSubscribers(?string $ifSkipped = null, array $arguments = []): self;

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
     * Sends an email the add-on declared (Registry::ownEmail), as the owner laid it out. Since version 64.
     *
     * @param string                $id     its OwnEmail::id()
     * @param array<string, string> $values what its values say, as plain text, and where its places lead, by name; one
     *                                      left out says nothing, and a text that names nothing else is left out with it
     *
     * @return bool whether the mail system accepted it
     *
     * @throws \InvalidArgumentException for an id nobody declared, a name it does not have, a place on a site it does not
     *                                   name, or what send() refuses
     */
    public function sendOwn(string $id, string $to, array $values = [], ?string $replyTo = null, ?string $language = null): bool;

    /**
     * Refuses what sendOwn() would, and an email that starts with what an email cannot hold; sends nothing, and the shop
     * need not have it: for a trial run. Since version 64.
     *
     * @param array<string, string> $values
     *
     * @throws \InvalidArgumentException
     */
    public function checkOwn(OwnEmail $email, string $to, array $values = [], ?string $replyTo = null, ?string $language = null): void;

    /**
     * The subject the owner gave an email of the add-on's own when they laid it out, as they wrote it: "Hello {first_name}".
     * Null while it goes as it starts. Since version 69.
     */
    public function laidOut(string $id): ?string;

    /** The screen where the owner lays out an email of the add-on's own; it takes the right to change settings. Since version 69. */
    public function layoutUrl(string $id): string;

    /**
     * Forgets how the owner laid out an email of the add-on's own, for one that is gone (Registry::ownEmailsFrom); one that is
     * still there goes as it starts again. Since version 69.
     */
    public function forgetOwn(string $id): void;

    /**
     * Where the shop's own emails go, such as the one about a new order: for what your add-on has to tell the owner.
     * Since version 67.
     */
    public function shopAddress(): string;

    /**
     * What a part says in an email, as HTML in the shop's look and by the rules of an add-on's part: for a preview, or
     * a test, of one the shop need not have. Since version 48.
     *
     * @throws \InvalidArgumentException for a piece that breaks a rule, saying which: in an email the part is left out whole
     */
    public function drawn(EmailPart $part, ShownEmail $email): string;
}
