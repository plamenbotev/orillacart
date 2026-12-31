<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Http;

use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The makers of the shop's products and their responsible persons in the EU, by name, with the brands and
 * categories each makes; nothing changes.
 */
#[Route('/makers', methods: ['GET'], capability: Capability::VIEW_CATALOG)]
final readonly class ListMakersAction implements RequestHandlerInterface
{
    public function __construct(
        private Makers $makers,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->makers->makers());
    }
}
