<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Http\Security;

use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Routing\RouteDefinition;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\ShownRights;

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

    /**
     * Refuses an answer whose views need a right the caller lacks (#[Shows]), whichever route made it. A customer's
     * own account and the public routes prove whose record it is themselves, so this holds for staff routes.
     *
     * @param list<string> $rights the rights the answer's views need
     * @param int          $status the answer's: an error's details are held to the same rights (PLAN 1165)
     *
     * @throws HttpException 403
     */
    public function checkShown(RouteDefinition $route, string $method, array $rights, int $status = 200): void
    {
        if (!$route->isStaff() || $this->granted($rights)) {
            return;
        }
        // A route that changes something first and then shows what its right does not cover is made wrong: it
        // should have refused before the change (or answer without the view, as mayShow() lets it). An error
        // changed nothing: what it did was rolled back.
        Contract::holds($status >= 400 || $route->isSafe($method) || !$route->changes, \sprintf('%s %s changed something, then answered with a view its right does not cover; check the right before the change.', $method, $route->path));

        throw HttpException::missingRight();
    }

    /** Whether the caller holds every right the views need: for a route that shows a view only to those who may see it. */
    public function mayShow(mixed $views): bool
    {
        return $this->granted(ShownRights::of($views));
    }

    /** @param list<string> $rights */
    private function granted(array $rights): bool
    {
        foreach ($rights as $right) {
            if (!$this->authorization->isGranted($right)) {
                return false;
            }
        }

        return true;
    }
}
