<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Http;

use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Returns\Application\ItemRefunds;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Gives money back for an order: through the provider that took the payment, as store credit, or as a record of money
 * the shop paid back itself. Items named go back with the charges for them (a deposit for the bottles); with the
 * amount left out, what they and the shipping are worth goes back, as a return of them would give. Stock can be put
 * back, and the customer is emailed.
 */
#[Tool(risk: Tool::MONEY, area: 'Payment')]
#[Route('/orders/{id}/refunds', methods: ['POST'], capability: Capability::REFUNDS, requirements: ['id' => '\d+'])]
final readonly class RefundOrderAction implements RequestHandlerInterface
{
    public function __construct(
        private ItemRefunds $refunds,
        private RequestMapper $input,
        private Authorization $authorization,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->refunds->refund(PathParameter::id($request), $this->input->body($request, MakeRefund::class), $this->authorization->userId()), 201);
    }
}
