<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Http;

use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Deletes a maker that no product and no other maker names.
 */
#[Route('/makers/{id}', methods: ['DELETE'], capability: Capability::CATALOG, requirements: ['id' => '\d+'])]
final readonly class DeleteMakerAction implements RequestHandlerInterface
{
    public function __construct(
        private Makers $makers,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->makers->delete(PathParameter::id($request));

        return $this->responder->noContent();
    }
}
