<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\EmailEditor;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The shop's emails: which the shop wrote itself, and when; nothing changes. */
#[Route('/emails', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ListEmailsAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailEditor $editor,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->editor->all());
    }
}
