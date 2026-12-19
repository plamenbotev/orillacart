<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Http;

use OrillaCart\Notifications\Application\Dto\SendOrderEmail;
use OrillaCart\Notifications\Application\OrderEmails;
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
 * Sends one of an order's emails again, such as when the customer lost it; answers whether it went, and when it did
 * not, why (`reason`): the order no longer has a reason for it (a reminder of payment for a paid order, an order made
 * anonymous), its template failed, or the mail system did not take it.
 */
#[Tool(risk: Tool::CUSTOMERS)]
#[Route('/orders/{id}/emails', methods: ['POST'], capability: Capability::ORDERS, requirements: ['id' => '\d+'])]
final readonly class SendOrderEmailAction implements RequestHandlerInterface
{
    public function __construct(
        private OrderEmails $emails,
        private RequestMapper $input,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->emails->resend(PathParameter::id($request), $this->input->body($request, SendOrderEmail::class)));
    }
}
