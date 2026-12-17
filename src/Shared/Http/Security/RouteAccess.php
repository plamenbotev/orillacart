<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Security;

use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Security\Capability;

/**
 * The one rule for who may call a route. The HTTP kernel enforces it for every request, and the REST
 * adapter also hands it to WordPress as the permission callback, so WordPress refuses on its own too.
 */
final readonly class RouteAccess
{
    public function __construct(private Authorization $authorization) {}

    /**
     * @param string $method the request's: a route that shows and changes asks less for looking
     *
     * @throws HttpException 401 for visitors, 403 for users without the capability
     */
    public function check(RouteDefinition $route, string $method): void
    {
        if ($route->isPublic() || $this->authorization->isGranted($route->capabilityFor($method))) {
            return;
        }

        if (!$this->authorization->isLoggedIn()) {
            throw HttpException::unauthorized();
        }
        // Staff are told it is their role; a customer learns nothing of the shop's staff from the answer.
        throw $route->isStaff() && $this->authorization->isGranted(Capability::STAFF) ? HttpException::missingRight() : HttpException::forbidden();
    }
}
