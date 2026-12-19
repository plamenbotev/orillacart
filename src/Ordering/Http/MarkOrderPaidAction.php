<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Http;

use OrillaCart\Ordering\Application\Dto\MarkOrderPaid;
use OrillaCart\Ordering\Application\OrderPayments;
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
 * The shop says the money of an order came, apart from moving it along.
 */
#[Tool(risk: Tool::MONEY)]
#[Route('/orders/{id}/paid', methods: ['POST'], capability: Capability::REFUNDS, requirements: ['id' => '\d+'])]
final readonly class MarkOrderPaidAction implements RequestHandlerInterface
{
    public function __construct(
        private OrderPayments $payments,
        private RequestMapper $input,
        private Authorization $authorization,
        private JsonResponder $responder,
        private OrderPresenter $presenter,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->presenter->forStaff($this->payments->markPaidByShop(PathParameter::id($request), $this->input->body($request, MarkOrderPaid::class)->note, $this->authorization->userId())));
    }
}
