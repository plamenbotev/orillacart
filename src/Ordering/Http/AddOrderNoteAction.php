<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Http;

use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\OrderService;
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

/** Adds a note to an order's history and answers with the order. A note for the customer is also emailed to them. */
#[Tool(risk: Tool::CUSTOMERS)]
#[Route('/orders/{id}/notes', methods: ['POST'], capability: Capability::ORDERS, requirements: ['id' => '\d+'])]
final readonly class AddOrderNoteAction implements RequestHandlerInterface
{
    public function __construct(
        private OrderService $orders,
        private RequestMapper $input,
        private Authorization $authorization,
        private JsonResponder $responder,
        private OrderPresenter $presenter,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->presenter->forStaff($this->orders->addNote(PathParameter::id($request), $this->input->body($request, AddOrderNote::class), $this->authorization->userId())), 201);
    }
}
