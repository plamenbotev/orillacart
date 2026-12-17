<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Http;

use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Shared\Extension\ExtensionFieldValues;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** One customer: their details, addresses, groups, orders and what they have spent; nothing changes. */
#[Route('/customers/{id}', methods: ['GET'], capability: Capability::VIEW_CUSTOMERS, requirements: ['id' => '\d+'])]
final readonly class ShowCustomerAction implements RequestHandlerInterface
{
    public function __construct(
        private CustomerService $customers,
        private ExtensionFieldValues $fields,
        private JsonResponder $responder,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $id = PathParameter::id($request);

        return $this->responder->ok($this->customers->customer($id)->withExtensions($this->fields->of('customer', $id)));
    }
}
