<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress\Hooks;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Agents\Application\UcpService;
use OrillaCart\Agents\Infrastructure\WordPress\WordPressAgentEndpoints;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * /.well-known/ucp at the site's root (design 75): the shop's UCP profile, which agents read first. Public, cached
 * for five minutes, with an ETag, as the spec asks; nothing while the owner has not switched selling through
 * agents on.
 */
#[AsHook('parse_request', method: 'serve', priority: 0)]
final readonly class UcpWellKnown
{
    public function __construct(
        private UcpService $ucp,
        private AgentLinks $links,
        private WordPressAgentEndpoints $endpoints,
    ) {}

    public function serve(): void
    {
        $path = wp_parse_url(\is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '', \PHP_URL_PATH);
        if (!\is_string($path) || !str_contains($path, '/.well-known/') || !$this->ucp->on()) {
            return;
        }
        $home = rtrim((string) wp_parse_url(home_url('/'), \PHP_URL_PATH), '/');
        $document = $path === $home . '/.well-known/ucp' ? $this->ucp->profile() : $this->linking($path, $home);
        if ($document === null) {
            return;
        }
        $body = (string) wp_json_encode($document, \JSON_UNESCAPED_SLASHES);
        $etag = '"' . md5($body) . '"';
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: public, max-age=300');
        header('ETag: ' . $etag);
        header('Access-Control-Allow-Origin: *');
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? null) === $etag) {
            status_header(304);
            exit;
        }
        status_header(200);
        echo $body;
        exit;
    }

    /**
     * Account linking's well-known documents (design 76), where it is on: the resource metadata of the UCP
     * endpoints (RFC 9728), at the root and with the endpoint's path after it, and the sign-in's metadata
     * (RFC 8414) with the issuer's path after it.
     *
     * @return array<string, mixed>|null
     */
    private function linking(string $path, string $home): ?array
    {
        $issuer = $this->links->issuer();
        if ($issuer === null) {
            return null;
        }
        $issuerPath = (string) wp_parse_url($issuer, \PHP_URL_PATH);
        $resourcePath = (string) wp_parse_url($this->endpoints->rest(), \PHP_URL_PATH);

        return match ($path) {
            $home . '/.well-known/oauth-protected-resource', '/.well-known/oauth-protected-resource' . $resourcePath => $this->links->protectedResource(),
            '/.well-known/oauth-authorization-server' . $issuerPath, '/.well-known/openid-configuration' . $issuerPath => $this->links->metadata(),
            default => null,
        };
    }
}
