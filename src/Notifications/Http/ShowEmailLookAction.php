<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\EmailLookService;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The logo, colours, font and foot every email has; nothing changes. */
#[Route('/email-look', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ShowEmailLookAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailLookService $looks,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->looks->current());
    }
}
