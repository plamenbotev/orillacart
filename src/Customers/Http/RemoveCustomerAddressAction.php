<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Http;

use OrillaCart\Customers\Application\AddressBook;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Shared\Http\Input\PathParameter;
use OrillaCart\Shared\Http\Output\JsonResponder;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Security\Capability;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Removes an address from a customer's address book, and answers with the customer as they are now. */
#[Route('/customers/{id}/addresses/{address}', methods: ['DELETE'], capability: Capability::CUSTOMERS, requirements: ['id' => '\d+', 'address' => AddressBook::ID_PATTERN])]
final readonly class RemoveCustomerAddressAction implements RequestHandlerInterface
{
    public function __construct(
        private CustomerService $customers,
        private JsonResponder $responder,
        private CustomerPresenter $presenter,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->responder->ok($this->presenter->forStaff($this->customers->removeAddressOf(PathParameter::id($request), PathParameter::string($request, 'address'))));
    }
}
