<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/**
 * What an add-on's route answers when JSON with status 200 is not enough: return it from the route's method.
 * Since version 42.
 *
 *     return Answer::json($appointment, 201);
 *     return Answer::file($csv, 'appointments.csv');
 *     return Answer::redirect(home_url('/booked/'));
 */
final readonly class Answer
{
    /** The headers a route may set, in lowercase, beside its own, which begin with OWN_HEADER. */
    private const array HEADERS = ['cache-control', 'content-language', 'etag', 'last-modified', 'retry-after'];
    private const string OWN_HEADER = 'x-addon-';

    /**
     * @param array<string, string> $headers by name in lowercase
     * @param list<string>          $hosts   where a redirect may go beside the site
     */
    private function __construct(
        public int $status,
        public mixed $data = null,
        public ?string $text = null,
        public ?string $fileName = null,
        public ?string $url = null,
        public array $headers = [],
        public array $hosts = [],
    ) {}

    /** @param int $status 200 to 299, or 400 to 599 for a problem the caller reads about in $data (Refused has a message) */
    public static function json(mixed $data, int $status = 200): self
    {
        return new self(self::status($status), $data);
    }

    /** Plain text, as some services want their answer. */
    public static function text(string $text, int $status = 200): self
    {
        return new self(self::status($status), text: $text);
    }

    /** A file for the browser to save, never to show or run. The end of its name says its kind. */
    public static function file(string $contents, string $name): self
    {
        return new self(200, text: $contents, fileName: $name);
    }

    /**
     * Sends a visitor's browser on: to the site itself, or to a host the site allows (WordPress's filter
     * allowed_redirect_hosts). A caller who is logged in is told no instead: that is a script with their sign-in,
     * which would follow it as them.
     *
     * @param list<string> $hosts others it may go to, over https: the add-on's own list, such as its payment provider's,
     *                            never one that comes from the request
     */
    public static function redirect(string $url, int $status = 303, array $hosts = []): self
    {
        if (!\in_array($status, [301, 302, 303, 307, 308], true)) {
            throw new \InvalidArgumentException(\sprintf('A redirect is 301, 302, 303, 307 or 308, not %d.', $status));
        }

        return new self($status, url: $url, hosts: $hosts);
    }

    /**
     * The answer with a header: Cache-Control (left out for a caller who is logged in, whose answers are kept
     * nowhere), Content-Language, ETag, Last-Modified, Retry-After, or one of the add-on's own that begins with X-Addon-.
     */
    public function withHeader(string $name, string $value): self
    {
        $key = strtolower($name);
        if (!\in_array($key, self::HEADERS, true) && preg_match('/^' . self::OWN_HEADER . '[a-z0-9-]{1,60}\z/', $key) !== 1) {
            throw new \InvalidArgumentException(\sprintf('A route may not set the header "%s"; one of its own begins with X-Addon-.', $name));
        }
        if (preg_match('/^[\x20-\x7e]{0,1000}\z/', $value) !== 1) {
            throw new \InvalidArgumentException(\sprintf('The header "%s" is one line of plain characters, at most 1000.', $name));
        }

        return new self($this->status, $this->data, $this->text, $this->fileName, $this->url, [$key => $value] + $this->headers, $this->hosts);
    }

    private static function status(int $status): int
    {
        if ($status < 200 || $status > 599 || ($status >= 300 && $status < 400)) {
            throw new \InvalidArgumentException(\sprintf('An answer has a status of 200 to 299 or 400 to 599, not %d.', $status));
        }

        return $status;
    }
}
