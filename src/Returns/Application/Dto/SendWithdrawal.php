<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * A consumer's declaration that they withdraw, as the withdrawal page takes it from anyone: which order, by its
 * number and the email it was placed with, their name, and what they withdraw from when it is not the whole order.
 * The email is also where the confirmation goes.
 */
final readonly class SendWithdrawal
{
    /**
     * What a name and a description may be written with. Both are repeated in an email to the order's address, so
     * they hold nothing a mail program would make a link of: no "@", no "//", no dot run into a word.
     */
    private const string PLAIN = '~\A(?:[\p{L}\p{M}\p{N}\s,;()#&+\'"’%*\-–!?_]|(?![<>])\p{S}|/(?!/)|:(?!/)|\.(?!\p{L}{2}))+\z~u';

    public function __construct(
        #[Assert\Positive]
        public int $number,
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $email,
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        #[Assert\Regex(pattern: self::PLAIN, message: 'Write your name without web or email addresses, and with a space after a full stop.')]
        public string $name,
        /** In the consumer's words, such as "the blue lamp"; null for the whole order. */
        #[Assert\NotBlank(allowNull: true, message: 'Say which items you withdraw from.')]
        #[Assert\Length(max: 500)]
        #[Assert\Regex(pattern: self::PLAIN, message: 'Describe the items without web or email addresses, and with a space after a full stop.')]
        public ?string $part = null,
    ) {}
}
