<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Signatures;

use Psr\Http\Message\ServerRequestInterface;

/**
 * A request as its sender signed it (RFC 9421): what was on the wire, not what a router made of it.
 */
final readonly class SignedMessage
{
    /** @var array<string, string> by lower-case name; a field sent more than once has its values joined by ", " */
    public array $headers;

    /**
     * @param string                $authority the address it was sent to: the receiver's own (fromRequest())
     * @param string                $path      the target's path as sent, percent-encoding and all
     * @param string                $query     what followed the "?", without it; "" for none
     * @param array<string, string> $headers
     */
    public function __construct(
        public string $method,
        public string $authority,
        public string $path,
        public string $query,
        array $headers,
        public string $body,
    ) {
        $named = [];
        foreach ($headers as $name => $value) {
            $named[strtolower($name)] = trim($value);
        }
        $this->headers = $named;
    }

    /**
     * The request as it came to the server, sent to the receiver's own address: the target it asked for
     * (REQUEST_URI), which a router may have read as another route since, and $authority for the host. The Host
     * the request named is the sender's to write, so a signature made for another site (and copied from its
     * traffic) would hold here too: what is signed is this site's address, whatever the request says. A server
     * that was given no target is read from the request's address.
     *
     * @param string $authority the receiver's own host, with its port when it has one (authorityOf())
     */
    public static function fromRequest(ServerRequestInterface $request, string $authority): self
    {
        $server = $request->getServerParams();
        $target = \is_string($server['REQUEST_URI'] ?? null) && str_starts_with($server['REQUEST_URI'], '/')
            ? $server['REQUEST_URI']
            : $request->getUri()->getPath() . ($request->getUri()->getQuery() === '' ? '' : '?' . $request->getUri()->getQuery());
        [$path, $query] = explode('?', $target, 2) + [1 => ''];
        $headers = [];
        foreach (array_keys($request->getHeaders()) as $name) {
            $headers[(string) $name] = $request->getHeaderLine((string) $name);
        }

        return new self($request->getMethod(), $authority, $path, $query, $headers, (string) $request->getBody());
    }

    /** The authority of an address (RFC 9421's @authority): its host, lower-case, and its port when it names one. */
    public static function authorityOf(string $url): string
    {
        $host = parse_url($url, \PHP_URL_HOST);
        $port = parse_url($url, \PHP_URL_PORT);

        return strtolower(\is_string($host) ? $host : '') . (\is_int($port) ? ':' . $port : '');
    }
}
