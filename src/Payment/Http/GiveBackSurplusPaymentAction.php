<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Http;

use OrillaCart\Payment\Application\Refunds;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Gives back all that is left of a second payment that completed for an order another payment paid, through the
 * provider that took it. The order stays as it is.
 */
#[Tool(risk: Tool::MONEY)]
#[Route('/payments/{id}/give-back', methods: ['POST'], capability: Capability::REFUNDS, requirements: ['id' => '\d+'])]
final readonly class GiveBackSurplusPaymentAction implements RequestHandlerInterface
{
    public function __construct(
        private Refunds $refunds,
        private Authorization $authorization,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->refunds->giveBackSurplus(PathParameter::id($request), $this->authorization->userId()));
    }
}
