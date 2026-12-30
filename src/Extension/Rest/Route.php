<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/**
 * On a public method of a class given to Registry::add(): answers a route of the site's REST API, below
 * /wp-json/orillacart/v1/addons. The method takes the Request, or nothing, and returns what is sent as JSON, or an
 * Answer; null is an answer without content. The shop checks who calls, and the nonce of what changes something,
 * before it runs. A route known only at run time goes to Registry::route(). Since version 41.
 *
 *     #[Route('GET', '/bookings/appointments/{id}', Access::ViewOrders, patterns: ['id' => '\d+'])]
 *     public function show(Request $request): array { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class Route
{
    /**
     * @param string        $method GET, POST, PUT, PATCH or DELETE; a GET changes nothing
     * @param string        $path   the add-on's own name, and what it likes below it; a {name} takes one part of it
     * @param Access|string $access who may call it, or the name of a staff right of the add-ons' own (Staff\StaffRight)
     * @param int|null      $limit  how many times in ten minutes one caller may, for what could be guessed at or
     *                              misused; what anyone may change has the shop's limit besides
     * @param array<string, string> $patterns what a {name} of the path may be, as a regular expression of the whole of
     *                              it; '.+' takes the slashes too. Any other path is not this route's. Since version 42
     * @param bool          $keys   whether the shop's API keys may call it, each as far as its role and scope allow: a
     *                              key that only reads never reaches what changes something. Since version 42
     * @param bool          $changes false for a route that is no GET and yet only works something out, such as a
     *                              price: keys that only read may call it, and the change log leaves it out. Since version 42
     * @param bool          $countsItself true for a route by which anyone, or a server, may change something and which counts its
     *                              callers with a limit of the add-on's own (Registry::limits()): the shop then counts
     *                              none, and still keeps robots out. Since version 42
     */
    public function __construct(
        public string $method,
        public string $path,
        public Access|string $access,
        public ?int $limit = null,
        public array $patterns = [],
        public bool $keys = false,
        public bool $changes = true,
        public bool $countsItself = false,
    ) {}
}
