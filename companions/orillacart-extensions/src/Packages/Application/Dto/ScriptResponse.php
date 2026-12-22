<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** What a route's or a page's handler answers with, made by the `respond` namespace. */
final readonly class ScriptResponse
{
    public const string JSON = 'json';
    public const string HTML = 'html';
    public const string REDIRECT = 'redirect';
    public const string ERROR = 'error';

    /**
     * @param array<string, mixed>|null $data the JSON body, or the data a template was rendered with
     * @param string|null               $html the template rendered, cleaned
     */
    public function __construct(
        public string $kind,
        public int $status,
        public ?array $data = null,
        public ?string $html = null,
        public ?string $url = null,
        public string $message = '',
    ) {}

    /**
     * A script's value as a JSON answer: a map as it is, a list as a list, anything else under `result`. A map
     * with no keys, or under 0, 1, 2…, at the top is its items, which WordPress writes as a list; inside the
     * answer such a map stays one.
     *
     * @param mixed $plain what Ops::plain() made of the value
     */
    public static function json(mixed $plain, int $status = 200): self
    {
        if ($plain instanceof \stdClass) {
            $plain = [];
        } elseif ($plain instanceof \ArrayObject) {
            $plain = $plain->getArrayCopy();
        }
        if (!\is_array($plain)) {
            return new self(self::JSON, $status, ['result' => $plain]);
        }
        $map = [];
        foreach ($plain as $key => $item) {
            $map[(string) $key] = $item;
        }

        return new self(self::JSON, $status, $map);
    }
}
