<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Notifications;

/**
 * An email of the add-on's own, which the owner lays out beside the shop's (Shop → Settings → Emails): the add-on says
 * what it starts as and what its texts may name, and sends it by its id. Since version 64.
 *
 *     $registry->ownEmail(new class implements OwnEmail { … });
 *     $registry->emails()->sendOwn('loyalty_birthday', $to, ['first_name' => 'Ada', 'gift' => $url], language: 'de_DE');
 *
 * What it says is asked in the language of the moment: the reader's when it is sent.
 */
interface OwnEmail
{
    /** Lowercase letters, digits and underscores, up to 40, starting with the add-on's own prefix: "loyalty_birthday". */
    public function id(): string;

    /** What the owner finds it by: "Birthday wishes". */
    public function title(): string;

    /** The add-on's name, shown beside the title. */
    public function addOn(): string;

    /**
     * What its texts may name, as {first_name}, by name: what the owner picks each by. `site_name` is the shop's, and always there.
     *
     * @return array<string, string> the names lowercase letters, digits and underscores, up to 40
     */
    public function values(): array;

    /**
     * Where its buttons may go besides an address, by name: what the owner picks each by. `shop` is always there.
     *
     * @return array<string, string> named as values() are, and none as one of those
     */
    public function places(): array;

    /**
     * What the values say in the owner's preview.
     *
     * @return array<string, string> by name; one left out says its label
     */
    public function samples(): array;

    /** The subject it starts with: "Happy birthday, {first_name}". */
    public function subject(): string;

    /**
     * What it starts with, until the owner lays it out: pieces as EmailPart::pieces() has them, a button's or a
     * picture's `to` one of places() where it has no `url`, and a picture one of the media library.
     *
     * @return list<array<string, mixed>>
     */
    public function pieces(): array;

    /**
     * The other sites its links, and the places it is sent with, may go to, by host: "track.example.com".
     *
     * @return list<string>
     */
    public function sites(): array;
}
