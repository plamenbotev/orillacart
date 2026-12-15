<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Http;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Security\ClientAddress;
use OrillaCart\Shared\Http\Security\RateLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The token and revocation endpoints of account linking (design 76): a code and its PKCE verifier for tokens, a
 * refresh token for new ones, or either token to end the link (RFC 7009). Platforms are public clients and prove
 * themselves with PKCE and the token itself, so no nonce: the action checks (signed). Errors are RFC 6749's.
 */
#[Route('/ucp/oauth/token', methods: ['POST'], capability: Route::PUBLIC, signed: true)]
#[Route('/ucp/oauth/revoke', methods: ['POST'], capability: Route::PUBLIC, signed: true)]
final readonly class LinkTokenAction implements RequestHandlerInterface
{
    public const string LIMIT = 'agent_link_token';

    public function __construct(
        private AgentLinks $links,
        private RateLimiter $limits,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->limits->hit(self::LIMIT, 'ip:' . ClientAddress::of($request->getServerParams())) !== null) {
            return self::fresh($this->responder->exact(['error' => 'slow_down', 'error_description' => 'Too many token requests; wait a little.'], 429));
        }
        $form = $request->getParsedBody();
        $form = \is_array($form) ? $form : [];
        if (str_ends_with($request->getUri()->getPath(), '/revoke')) {
            $this->links->revoke($form);

            return self::fresh($this->responder->exact(new \stdClass(), 200));
        }
        [$status, $answer] = $this->links->tokenAnswer($form);

        return self::fresh($this->responder->exact($answer, $status));
    }

    /** Tokens are never kept by a cache on the way. */
    private static function fresh(ResponseInterface $response): ResponseInterface
    {
        return $response->withHeader('Cache-Control', 'no-store')->withHeader('Pragma', 'no-cache');
    }
}
