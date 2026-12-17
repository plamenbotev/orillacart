<?php

declare(strict_types=1);

namespace OrillaCart\Search\Http;

use OrillaCart\Search\Application\SearchEngines;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Shows the search engine the shop uses, how far behind its index is, and products that failed to index; nothing
 * changes.
 */
#[Route('/search-engine', methods: ['GET'], capability: Capability::VIEW_CATALOG)]
final readonly class ShowSearchEngineAction implements RequestHandlerInterface
{
    public function __construct(
        private SearchEngines $engines,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->engines->current());
    }
}
