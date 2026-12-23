<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\AgentEndpoints;
use OrillaCart\Agents\Application\LinkEndpoints;

/**
 * The REST and MCP endpoints under the shop's namespace, and the link that hands a session's cart to the buyer:
 * the session's handover id with a signature of it, so only who was given the link opens that cart, and the link
 * says nothing that opens the session at the endpoints (PLAN 1331).
 */
final readonly class WordPressAgentEndpoints implements AgentEndpoints, LinkEndpoints
{
    /** The query parameter of the page where a buyer links their account. */
    public const string LINK = 'orillacart_agent_link';

    public const string SESSION = 'orillacart_agent_checkout';
    public const string SIGNATURE = 'orillacart_agent_sig';

    public function profile(): string
    {
        return home_url('/.well-known/ucp');
    }

    public function rest(): string
    {
        return untrailingslashit(rest_url('orillacart/v1/ucp'));
    }

    public function mcp(): string
    {
        return untrailingslashit(rest_url('orillacart/v1/ucp/mcp'));
    }

    public function shop(): string
    {
        return home_url('/');
    }

    public function product(int $productId): ?string
    {
        $url = get_post_status($productId) === 'publish' ? get_permalink($productId) : false;

        return \is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * The issuer is the UCP endpoint's /oauth address, so a platform that appends a discovery path to it reaches
     * the metadata with no rewrite rule. A site without pretty permalinks has no such address, and one served
     * over plain http beyond this machine would send tokens in the clear: neither links accounts.
     */
    public function issuer(): ?string
    {
        $permalinks = get_option('permalink_structure');
        if (!\is_string($permalinks) || $permalinks === '') {
            return null;
        }
        $issuer = $this->rest() . '/oauth';
        $parts = wp_parse_url($issuer);
        if (!\is_array($parts) || isset($parts['query'])) {
            return null;
        }

        return ($parts['scheme'] ?? '') === 'https' || \in_array($parts['host'] ?? '', ['localhost', '127.0.0.1'], true) ? $issuer : null;
    }

    public function authorization(): string
    {
        return add_query_arg([self::LINK => '1'], home_url('/'));
    }

    public function token(): string
    {
        return $this->rest() . '/oauth/token';
    }

    public function revocation(): string
    {
        return $this->rest() . '/oauth/revoke';
    }

    public function resourceMetadata(): string
    {
        return home_url('/.well-known/oauth-protected-resource');
    }

    public function continueUrl(string $handoverId): string
    {
        return add_query_arg([self::SESSION => $handoverId, self::SIGNATURE => self::sign($handoverId)], home_url('/'));
    }

    public function verify(string $handoverId, string $signature): bool
    {
        return hash_equals(self::sign($handoverId), $signature);
    }

    private static function sign(string $handoverId): string
    {
        return substr(hash_hmac('sha256', 'agent-checkout|' . get_current_blog_id() . '|' . $handoverId, wp_salt('auth')), 0, 32);
    }
}
