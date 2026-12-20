<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Tax;

/**
 * VIES's REST API in memory, behind WordPress's HTTP API (pre_http_request), for the integration tests: nothing goes
 * to the EU's server (PLAN 1160). A number it knows answers as VIES does, valid with its name or "---"; one it does
 * not, invalid; down, it answers as VIES does when a member state's register is away (MS_UNAVAILABLE). Any other
 * address is left to WordPress.
 */
final class FakeViesServer
{
    public const string URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/ms/';

    /** @var array<string, ?string> names by number, prefix first */
    public array $known = [];
    public bool $down = false;
    /** @var list<string> the numbers asked about, prefix first */
    public array $asked = [];
    private ?\Closure $filter = null;

    public function install(): void
    {
        $this->filter = function (mixed $preempt, mixed $arguments, mixed $url): mixed {
            if (!\is_string($url) || !str_starts_with($url, self::URL) || preg_match('#/ms/([^/]+)/vat/([^/?]+)$#', $url, $asked) !== 1) {
                return $preempt;
            }
            $number = rawurldecode($asked[1]) . rawurldecode($asked[2]);
            $this->asked[] = $number;
            if ($this->down) {
                return self::reply(['isValid' => false, 'userError' => 'MS_UNAVAILABLE', 'name' => '---']);
            }
            $known = \array_key_exists($number, $this->known);

            return self::reply(['isValid' => $known, 'userError' => $known ? 'VALID' : 'INVALID', 'name' => $known ? ($this->known[$number] ?? '---') : '---']);
        };
        add_filter('pre_http_request', $this->filter, 10, 3);
    }

    public function uninstall(): void
    {
        if ($this->filter !== null) {
            remove_filter('pre_http_request', $this->filter, 10);
            $this->filter = null;
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: list<mixed>, filename: null}
     */
    private static function reply(array $body): array
    {
        return ['headers' => ['content-type' => 'application/json'], 'body' => (string) json_encode($body), 'response' => ['code' => 200, 'message' => 'OK'], 'cookies' => [], 'filename' => null];
    }
}
