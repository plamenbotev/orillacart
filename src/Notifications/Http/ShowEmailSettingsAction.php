<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\EmailSettingsService;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Who the shop's emails come from, where the shop's own go, which are turned off, and when the reminders go; nothing
 * changes.
 */
#[Route('/email-settings', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ShowEmailSettingsAction implements RequestHandlerInterface
{
    public function __construct(
        private EmailSettingsService $settings,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->settings->current());
    }
}
