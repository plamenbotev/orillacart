<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Http;

use OrillaCart\Checkout\Application\Dto\AdjustOrderPrice;
use OrillaCart\Checkout\Application\OrderEditing;
use OrillaCart\Ordering\Http\OrderPresenter;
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

/** Changes the price of an order on hold, or of one of its items; its taxes are worked out again. */
#[Tool(risk: Tool::MONEY)]
#[Route('/orders/{id}/adjustments', methods: ['POST'], capability: Capability::ORDERS, requirements: ['id' => '\d+'])]
final readonly class AdjustOrderPriceAction implements RequestHandlerInterface
{
    public function __construct(
        private OrderEditing $editing,
        private RequestMapper $input,
        private Authorization $authorization,
        private JsonResponder $responder,
        private OrderPresenter $presenter,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->presenter->forStaff($this->editing->adjust(PathParameter::id($request), $this->input->body($request, AdjustOrderPrice::class), $this->authorization->userId())), 201);
    }
}
