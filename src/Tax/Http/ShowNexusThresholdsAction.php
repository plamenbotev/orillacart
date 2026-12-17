<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Http;

use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tax\Application\NexusThresholdSettings;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The economic nexus thresholds the shop goes by. */
#[Route('/tax/nexus-thresholds', methods: ['GET'], capability: Capability::VIEW_SETTINGS)]
final readonly class ShowNexusThresholdsAction implements RequestHandlerInterface
{
    public function __construct(
        private NexusThresholdSettings $thresholds,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->thresholds->current());
    }
}
