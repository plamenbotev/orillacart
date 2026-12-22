<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * What was asked for is not done, and the message says why to whoever asked: the base of every refusal of the
 * extensions' own. Where it leaves for a person it is translated, the values put in after (PackageRefusals);
 * getMessage() is the English sentence, for logs and scripts.
 */
class Refusal extends \DomainException
{
    /**
     * @param string                  $template English, with sprintf() placeholders for the values
     * @param list<int|float|string>  $values
     * @param int                     $status   the HTTP status of the answer: 404 for what is not there, 409 for what is there already
     * @param array<string, mixed>    $details  more for the answer's data, such as what is there already
     */
    public function __construct(
        public readonly string $template,
        public readonly string $errorCode = 'orillacart_rule_violation',
        ?\Throwable $previous = null,
        public readonly array $values = [],
        public readonly int $status = 422,
        public readonly array $details = [],
    ) {
        parent::__construct(self::filled($template, $values), 0, $previous);
    }

    /**
     * The template, or a translation of it, with the values in; as it is when it has no place for them (a translation
     * that lost a placeholder).
     *
     * @param list<int|float|string> $values
     */
    public static function filled(string $template, array $values): string
    {
        try {
            return $values === [] ? $template : vsprintf($template, $values);
        } catch (\ValueError) {
            return $template;
        }
    }
}
