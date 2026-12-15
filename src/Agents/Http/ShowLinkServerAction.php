<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Http;

use OrillaCart\Agents\Application\AgentLinks;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The metadata of the sign-in buyers link their account through (RFC 8414), where a platform looks for it by
 * appending a discovery path to the issuer; the site's root well-known addresses answer the same (UcpWellKnown).
 */
#[Route('/ucp/oauth/.well-known/oauth-authorization-server', methods: ['GET'], capability: Route::PUBLIC)]
#[Route('/ucp/oauth/.well-known/openid-configuration', methods: ['GET'], capability: Route::PUBLIC)]
final readonly class ShowLinkServerAction implements RequestHandlerInterface
{
    public function __construct(
        private AgentLinks $links,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->links->on()) {
            throw HttpException::notFound();
        }

        return $this->responder->exact($this->links->metadata())->withHeader('Cache-Control', 'public, max-age=300');
    }
}
