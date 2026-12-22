<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/**
 * On a public method of a class given to Registry::add(): answers a route of the site's REST API, below
 * /wp-json/orillacart/v1/addons. The method takes the Request, or nothing, and returns what is sent as JSON; null is
 * an answer without content. The shop checks who calls, and the nonce of what changes something, before it runs.
 * Since version 41.
 *
 *     #[Route('GET', '/bookings/appointments/{id}', Access::ViewOrders)]
 *     public function show(Request $request): array { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class Route
{
    /**
     * @param string        $method GET, POST, PUT, PATCH or DELETE; a GET changes nothing
     * @param string        $path   starts with the add-on's own name; a {name} takes one part of it
     * @param Access|string $access who may call it, or the name of a staff right of the add-ons' own (Staff\StaffRight)
     * @param int|null      $limit  how many times in ten minutes one caller may, for what could be guessed at or
     *                              misused; what anyone may change has the shop's limit besides
     */
    public function __construct(
        public string $method,
        public string $path,
        public Access|string $access,
        public ?int $limit = null,
    ) {}
}
