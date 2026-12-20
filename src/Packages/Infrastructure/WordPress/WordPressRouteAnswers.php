<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\RouteAnswers;
use OrillaCart\Search\Infrastructure\WordPress\IndexChanges;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\WordPress\Transients;
use Psr\Clock\ClockInterface;

/**
 * Route answers in the site's persistent object cache where it has one, shared by every request; in transients
 * otherwise, which WordPress removes once they are old. The search index's generation is part of the key, so a
 * product changed is a new answer the next time, whatever the seconds left.
 */
final readonly class WordPressRouteAnswers implements RouteAnswers
{
    private const string GROUP = 'orillacart_route_answers';

    private const int MAX_QUERY = 1024;
    private const int MAX_ANSWER = 262144;
    private const int MAX_ANSWERS = 500;

    public function __construct(private Currencies $currencies, private ContentLanguages $languages, private ClockInterface $clock) {}

    public function get(string $scope, string $path, array $query): ?array
    {
        $key = $this->key($scope, $path, $query);
        $known = wp_using_ext_object_cache() ? wp_cache_get($key, self::GROUP) : get_transient($key);
        if (!\is_array($known) || !\is_int($known['status'] ?? null) || !\is_array($known['body'] ?? null)) {
            return null;
        }
        $body = [];
        foreach ($known['body'] as $name => $value) {
            $body[(string) $name] = $value;
        }

        return ['status' => $known['status'], 'body' => $body];
    }

    public function set(string $scope, string $path, array $query, array $answer, int $seconds): void
    {
        // Kept only what is small and of a route that has not been kept too often: every other query string a
        // visitor writes (?z=1, ?z=2, …) would be one more answer in the options table, for as long as it is kept.
        if (\strlen(serialize($query)) > self::MAX_QUERY || \strlen(serialize($answer)) > self::MAX_ANSWER || !$this->room($scope, $path, $seconds)) {
            return;
        }
        $key = $this->key($scope, $path, $query);
        if (wp_using_ext_object_cache()) {
            wp_cache_set($key, $answer, self::GROUP, $seconds);
        } else {
            Transients::keep($key, $answer, $seconds);
        }
    }

    /** Whether the route may keep one more answer: at most MAX_ANSWERS of them made in the time one is kept. */
    private function room(string $scope, string $path, int $seconds): bool
    {
        // By the route as declared, whatever stands in its address: every other {id} a visitor writes would otherwise
        // have a count of its own. (The path is the route, then "|" and its parameters as PHP writes an array.)
        $route = strstr($path, '|a:', true);
        $counter = 'orillacart_route_n_' . md5($scope . '|' . ($route === false ? $path : $route));
        if (wp_using_ext_object_cache()) {
            wp_cache_add($counter, 0, self::GROUP, $seconds);

            return (int) wp_cache_incr($counter, 1, self::GROUP) <= self::MAX_ANSWERS;
        }
        // The count with when it began: saving it again would otherwise put its own end off for ever.
        $kept = get_transient($counter);
        $now = $this->clock->now()->getTimestamp();
        [$made, $since] = \is_array($kept) && \is_int($kept[0] ?? null) && \is_int($kept[1] ?? null) && $now - $kept[1] < $seconds ? [$kept[0], $kept[1]] : [0, $now];
        if ($made >= self::MAX_ANSWERS) {
            return false;
        }
        Transients::keep($counter, [$made + 1, $since], $seconds);

        return true;
    }

    /** @param array<array-key, mixed> $query */
    private function key(string $scope, string $path, array $query): string
    {
        self::sort($query);

        return 'orillacart_route_' . md5(serialize([$scope, $path, $query, $this->languages->current()->locale ?? determine_locale(), $this->currencies->current(), IndexChanges::generation()]));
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
