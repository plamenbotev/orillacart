<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Notifications\EmailPart;
use OrillaCart\Extension\Notifications\ShownEmail;
use OrillaCart\Notifications\Application\Dto\EmailPartView;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\ButtonPiece;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Notifications\Domain\Layout\PicturePiece;
use OrillaCart\Shared\Extension\InstalledExtensions;
use Psr\Log\LoggerInterface;

/**
 * The parts add-ons bring to the shop's emails (design 91), named "add-on-" and their id in an email's pieces. An add-on
 * answers pieces, read by the rules the owner's own are, and the shop writes them; what breaks a rule is left out whole,
 * and the email goes without it.
 */
final readonly class AddOnEmailParts
{
    private const int MOST_PIECES = 30;
    /** Mail programs cut a message of some 100 KB: no part takes more than this of it. */
    private const int LONGEST = 32 * 1024;

    public function __construct(
        private InstalledExtensions $extensions,
        private Site $site,
        private LoggerInterface $logger,
    ) {}

    /** @return list<EmailPartView> those the email may show */
    public function offered(EmailMessage $message): array
    {
        $offered = [];
        foreach ($this->extensions->emailParts() as $part) {
            try {
                if (self::fits($part, $message)) {
                    $offered[] = new EmailPartView(EmailMessage::ADD_ON . $part->id(), $part->title(), $part->description(), $part->addOn());
                }
            } catch (\Throwable $e) {
                $this->failed($part, $e);
            }
        }

        return $offered;
    }

    /**
     * What each of the parts named says in the email; nothing for one the shop has no more, or that failed.
     *
     * @param list<string>         $names
     * @param array<string, mixed> $context what the email is written with
     *
     * @return array<string, string> as HTML, by name
     */
    public function drawn(array $names, EmailMessage $message, EmailLook $look, array $context, bool $preview): array
    {
        $drawn = array_fill_keys($names, '');
        foreach ($names === [] ? [] : $this->extensions->emailParts() as $part) {
            $name = EmailMessage::ADD_ON . $part->id();
            if (!isset($drawn[$name])) {
                continue;
            }
            try {
                if (self::fits($part, $message)) {
                    $drawn[$name] = $this->html($part, self::shown($part, $message, $context, $preview), $look);
                }
            } catch (\Throwable $e) {
                $this->failed($part, $e);
            }
        }

        return $drawn;
    }

    /** @throws EmailRuleViolation */
    private function html(EmailPart $part, ShownEmail $email, EmailLook $look): string
    {
        $pieces = $part->pieces($email);
        if ($pieces === []) {
            return '';
        }
        $layout = EmailLayout::from($part->id(), $pieces);
        if (\count($layout->all()) > self::MOST_PIECES) {
            throw new EmailRuleViolation('A part of an email has up to %d pieces.', 'orillacart_email_pieces', values: [self::MOST_PIECES]);
        }
        if ($layout->parts() !== [] || $layout->places() !== []) {
            throw new EmailRuleViolation('An add-on\'s part shows no part of another\'s, and its buttons go to an address.', 'orillacart_email_part');
        }
        $sites = array_map(strtolower(...), [self::host($this->site->url()), ...$part->sites()]);
        foreach (self::addresses($layout) as $address) {
            $host = self::host($address);
            if ($host === '' || !\in_array($host, $sites, true)) {
                throw new EmailRuleViolation('"%s" is not on the shop\'s site, nor on one the add-on names.', 'orillacart_email_address', values: [$address]);
            }
        }
        // No values: what looks like one in an add-on's words, or in a person's in them, stays as it is written.
        $html = new EmailHtml($look, [], [], $this->site->imageUrl(...))->of($layout->pieces);
        if (\strlen($html) > self::LONGEST) {
            throw new EmailRuleViolation('A part of an email takes up to %d KB.', 'orillacart_email_part', values: [intdiv(self::LONGEST, 1024)]);
        }

        return $html;
    }

    /** @return list<string> where its links, buttons and pictures lead, and where its pictures are */
    private static function addresses(EmailLayout $layout): array
    {
        $addresses = array_merge([], ...array_map(EmailText::links(...), $layout->texts()));
        foreach ($layout->all() as $piece) {
            if ($piece instanceof ButtonPiece || $piece instanceof PicturePiece) {
                $addresses[] = $piece->leads?->url;
            }
            if ($piece instanceof PicturePiece) {
                $addresses[] = $piece->source;
            }
        }

        return array_values(array_filter($addresses, \is_string(...)));
    }

    /** The host of an address of the web, as a browser reads it; empty for any other. */
    private static function host(string $address): string
    {
        $url = \Uri\WhatWg\Url::parse($address);

        return $url !== null && \in_array($url->getScheme(), ['http', 'https'], true) ? strtolower((string) $url->getAsciiHost()) : '';
    }

    private static function fits(EmailPart $part, EmailMessage $message): bool
    {
        return array_any($part->about(), static fn(ShopRecord $record): bool => \in_array($record->value, $message->records, true));
    }

    /**
     * The email as the part is told of it: only the records it says it is about.
     *
     * @param array<string, mixed> $context
     */
    private static function shown(EmailPart $part, EmailMessage $message, array $context, bool $preview): ShownEmail
    {
        $about = $part->about();
        $id = static fn(ShopRecord $record): ?int => \in_array($record, $about, true) ? EmailFields::id($record->value, $context) : null;

        return new ShownEmail($message->kind, $id(ShopRecord::Order), $id(ShopRecord::Customer), $id(ShopRecord::Product), ($context['for_shop'] ?? false) === true, $preview);
    }

    private function failed(EmailPart $part, \Throwable $e): void
    {
        $this->logger->warning('The part "{part}" an extension brings to the emails is left out of one: {message}', ['part' => $part->id(), 'message' => $e->getMessage(), 'exception' => $e]);
    }
}
