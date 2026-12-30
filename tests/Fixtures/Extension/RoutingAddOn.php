<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Refused;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;

/** An add-on's class that answers routes: a visitor's, a customer's, and staff's by a right of the shop's and one of its own. */
final class RoutingAddOn
{
    /** @return array<string, mixed> */
    #[Route('GET', '/test-shop/notes/{id}', Access::Anyone, limit: 3)]
    public function note(Request $request): array
    {
        return ['id' => $request->params['id'], 'query' => $request->query, 'user' => $request->userId];
    }

    /** @return array<string, mixed> */
    #[Route('POST', '/test-shop/notes', Access::Anyone)]
    public function write(Request $request): array
    {
        return ['body' => $request->body, 'raw' => $request->raw, 'type' => $request->headers['content-type'] ?? null];
    }

    /** @return array<string, mixed> */
    #[Route('POST', '/test-shop/told', Access::Server, limit: 2)]
    public function told(Request $request): array
    {
        return ['raw' => $request->raw, 'user' => $request->userId];
    }

    /** @return array<string, mixed> */
    #[Route('GET', '/test-shop/mine', Access::Customer)]
    public function mine(Request $request): array
    {
        return ['user' => $request->userId];
    }

    /** @return list<string> */
    #[Route('GET', '/test-shop/orders', Access::ViewOrders)]
    public function orders(): array
    {
        return ['orders'];
    }

    #[Route('DELETE', '/test-shop/bookings/{id}', 'test_bookings')]
    public function cancel(): void {}

    #[Route('GET', '/test-shop/refuses', Access::Anyone)]
    public function refuses(): never
    {
        throw new Refused('There is no such note.', 404);
    }

    #[Route('GET', '/test-shop/fails', Access::Anyone)]
    public function fails(): never
    {
        throw new \RuntimeException('The calendar did not answer.');
    }
}
