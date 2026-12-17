<?php

declare(strict_types=1);

namespace OrillaCart\Settings\Http;

use OrillaCart\Settings\Application\StatusReport;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Shows how the shop stands: its checks' findings, with what to do, and what it runs on; nothing changes. */
#[Route('/status', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ShowStatusAction implements RequestHandlerInterface
{
    public function __construct(
        private StatusReport $status,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->status->report());
    }
}
