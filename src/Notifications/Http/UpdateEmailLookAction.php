<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\Dto\UpdateEmailLook;
use OrillaCart\Notifications\Application\EmailLookService;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Changes the logo, colours, font and foot of every email the shop sends. */
#[Tool(risk: Tool::CUSTOMERS)]
#[Route('/email-look', methods: ['PUT'], capability: Capability::SETTINGS)]
final readonly class UpdateEmailLookAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailLookService $looks,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->looks->update($this->input->body($request, UpdateEmailLook::class)));
    }
}
