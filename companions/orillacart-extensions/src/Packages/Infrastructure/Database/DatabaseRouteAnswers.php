<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCart\Extension\Shop;
use OrillaCartExtensions\Packages\Application\RouteAnswers;

/**
 * Route answers in the companion's own table, a fixed number for each route. The catalogue's version is part of the key,
 * so a product changed is a new answer the next time, whatever the seconds left.
 */
final readonly class DatabaseRouteAnswers implements RouteAnswers
{
    private const int MAX_QUERY = 1024;
    private const int MAX_ANSWER = 262144;
    /** The most answers of one route kept at a time, and the most bytes under all of them. */
    private const int MAX_ANSWERS = 500;
    private const int MAX_BYTES = 8388608;

    public function __construct(private Shop $shop, private KeptValues $kept) {}

    public function get(string $extension, string $build, string $path, array $query): ?array
    {
        $value = $this->kept->get($extension, self::route($path), $this->key($build, $path, $query));
        // A map inside the answer stays one: {} is not [].
        $answer = $value === null ? null : json_decode($value, false, 512, \JSON_THROW_ON_ERROR);
        if (!$answer instanceof \stdClass || !\is_int($answer->status ?? null) || !($answer->body ?? null) instanceof \stdClass) {
            return null;
        }
        $body = [];
        foreach (get_object_vars($answer->body) as $name => $value) {
            $body[(string) $name] = $value;
        }

        return ['status' => $answer->status, 'body' => $body];
    }

    public function set(string $extension, string $build, string $path, array $query, array $answer, int $seconds): void
    {
        $value = json_encode(['status' => $answer['status'], 'body' => (object) $answer['body']], \JSON_PRESERVE_ZERO_FRACTION);
        if ($value === false || \strlen($value) > self::MAX_ANSWER || \strlen(serialize($query)) > self::MAX_QUERY) {
            return;
        }
        $this->kept->put($extension, self::route($path), $this->key($build, $path, $query), $value, $seconds, self::MAX_ANSWERS, self::MAX_BYTES);
    }

    /** The route as declared, whatever stands in its address: every other {id} a visitor writes has no room of its own. */
    private static function route(string $path): string
    {
        // The path is the route, then "|" and its parameters as PHP writes an array.
        $route = strstr($path, '|a:', true);

        return md5($route === false ? $path : $route);
    }

    /**
     * Hashed, so that no address a visitor asked with stands in the table.
     *
     * @param array<array-key, mixed> $query
     */
    private function key(string $build, string $path, array $query): string
    {
        self::sort($query);

        return hash('sha256', serialize([$build, $path, $query, $this->shop->language(), $this->shop->shopperCurrency(), $this->shop->catalogVersion()]));
    }

    /**
     * The same choices in another order are the same request.
     *
     * @param array<array-key, mixed> $query
     */
    private static function sort(array &$query): void
    {
        array_is_list($query) ? sort($query) : ksort($query);
        foreach ($query as &$value) {
            if (\is_array($value)) {
                self::sort($value);
            }
        }
    }
}
