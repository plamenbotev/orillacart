<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Http;

use OrillaCart\Returns\Application\Dto\RefundWorthQuery;
use OrillaCart\Returns\Application\ItemRefunds;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Input\RequestMapper;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * What refunding some of an order's items, and its shipping, would give back: their share of what was paid, after
 * the coupons and free items, with the charges that go with them (a deposit for the bottles), as a return of them
 * would give. Changes nothing.
 */
#[Tool(unasked: 'works out an amount; changes nothing', area: 'Payment')]
#[Route('/orders/{id}/refunds/worth', methods: ['POST'], capability: Capability::REFUNDS, requirements: ['id' => '\d+'])]
final readonly class RefundWorthAction implements RequestHandlerInterface
{
    public function __construct(
        private ItemRefunds $refunds,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->refunds->worth(PathParameter::id($request), $this->input->body($request, RefundWorthQuery::class)));
    }
}
