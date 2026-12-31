<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Http;

use OrillaCart\Catalog\Application\Dto\SaveMaker;
use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Changes a maker's name, address, contact, responsible person and what it makes: every product page that names it
 * shows the change.
 */
#[Tool(risk: Tool::PUBLISHING)]
#[Route('/makers/{id}', methods: ['PUT'], capability: Capability::CATALOG, requirements: ['id' => '\d+'])]
final readonly class UpdateMakerAction implements RequestHandlerInterface
{
    public function __construct(
        private Makers $makers,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->makers->update(PathParameter::id($request), $this->input->body($request, SaveMaker::class)));
    }
}
