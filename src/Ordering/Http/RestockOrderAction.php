<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Http;

use OrillaCart\Ordering\Application\Dto\RestockItems;
use OrillaCart\Ordering\Application\OrderRefunds;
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
 * Items of a refunded order came back: they go back in stock.
 */
#[Tool(unasked: 'refunded items back in stock')]
#[Route('/orders/{id}/restock', methods: ['POST'], capability: Capability::ORDERS, requirements: ['id' => '\d+'])]
final readonly class RestockOrderAction implements RequestHandlerInterface
{
    public function __construct(
        private OrderRefunds $orderRefunds,
        private RequestMapper $input,
        private Authorization $authorization,
        private JsonResponder $responder,
        private OrderPresenter $presenter,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->presenter->forStaff($this->orderRefunds->restock(PathParameter::id($request), $this->input->body($request, RestockItems::class), $this->authorization->userId())));
    }
}
