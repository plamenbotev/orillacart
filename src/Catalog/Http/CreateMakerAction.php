<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Http;

use OrillaCart\Catalog\Application\Dto\SaveMaker;
use OrillaCart\Catalog\Application\Makers;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * The shop adds a maker: its name, postal address and email or web page, which the product pages show to everyone, and
 * the brands and categories it makes. One outside the EU names its responsible person there.
 */
#[Tool(risk: Tool::PUBLISHING)]
#[Route('/makers', methods: ['POST'], capability: Capability::CATALOG)]
final readonly class CreateMakerAction implements RequestHandlerInterface
{
    public function __construct(
        private Makers $makers,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->makers->create($this->input->body($request, SaveMaker::class)), 201);
    }
}
