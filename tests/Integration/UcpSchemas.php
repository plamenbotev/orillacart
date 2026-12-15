<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use OrillaCart\Agents\Application\Ucp;

/**
 * UCP's published JSON Schemas (PLAN 675), as copied to tests/Fixtures/Ucp/schemas from
 * https://ucp.dev/<version>/schemas/ (Apache License 2.0): what an answer of the shop's is checked against.
 */
final class UcpSchemas
{
    private static ?Validator $validator = null;

    /**
     * What is wrong with an answer of a UCP route: checked against an error's schema, or the one of what the
     * route gives. Null when it conforms, and for what is no UCP document (WordPress's own refusal of a route).
     */
    public static function wrongAnswer(string $route, \WP_REST_Response $response): ?string
    {
        $json = (string) wp_json_encode($response->get_data());
        $answer = json_decode($json, true);
        if (!\is_array($answer) || !\is_array($answer['ucp'] ?? null)) {
            return null;
        }
        $schema = match (true) {
            ($answer['ucp']['status'] ?? null) === 'error' => 'common/types/error_response.json',
            str_contains($route, '/ucp/catalog/search') => 'shopping/catalog_search.json#/$defs/search_response',
            str_contains($route, '/ucp/catalog/lookup') => 'shopping/catalog_lookup.json#/$defs/lookup_response',
            str_contains($route, '/ucp/checkout-sessions') => 'shopping/checkout.json',
            str_contains($route, '/ucp/carts') => 'shopping/cart.json',
            str_contains($route, '/ucp/orders') => 'shopping/order.json',
            default => null,
        };
        $wrong = $schema === null ? null : self::wrong($schema, $json);

        return $wrong === null ? null : "{$schema}: {$wrong}";
    }

    /**
     * What is wrong with the answer by the schema, or null when it conforms.
     *
     * @param string $json   the answer as it goes over the wire: its objects stay objects, its lists lists
     * @param string $schema the schema's path under schemas/, with the definition it names when it is not the
     *                       whole file: "shopping/checkout.json", "shopping/catalog_search.json#/$defs/search_response"
     */
    public static function wrong(string $schema, string $json): ?string
    {
        if (self::$validator === null) {
            self::$validator = new Validator();
            self::$validator->setMaxErrors(5);
            self::$validator->resolver()?->registerPrefix(Ucp::url('schemas/'), \dirname(__DIR__) . '/Fixtures/Ucp/schemas/');
        }
        $result = self::$validator->validate(json_decode($json), Ucp::url('schemas/' . $schema));
        $error = $result->error();

        return $error === null ? null : (string) json_encode(new ErrorFormatter()->format($error, false), \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }
}
