<?php

declare(strict_types=1);

namespace CompanionExample\Notes\Http;

use CompanionExample\Notes\Application\ExampleNotes;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** How many notes the example companion keeps: a route of a companion, answered as the core's are. */
#[Route('/companion-example/notes', methods: ['GET'], capability: Capability::MANAGE_SHOP)]
final readonly class ExampleNotesAction implements RequestHandlerInterface
{
    public function __construct(
        private ExampleNotes $notes,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok(['notes' => $this->notes->count()]);
    }
}
