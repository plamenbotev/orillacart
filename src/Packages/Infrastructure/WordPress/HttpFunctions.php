<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Packages\Application\Host\HourlyQuota;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\Host\EncodingFunctions;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Domain\EmptyMap;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Scripting\Domain\ScriptFailure;
use OrillaCart\Shared\WordPress\OutboundRequests;

/**
 * `http`: calls out of the shop, to the hosts the extension declared and a manager granted, over HTTPS, with a
 * short timeout and a cap on the answer; to public addresses only, with no redirect followed (a 3xx is the answer,
 * and its location a host the extension must have declared too). Local names work in development only. A host that does not answer is an `unavailable` failure the script may
 * catch, and the shop's provider handling knows. A call waits at most what the run has left of its time, and an
 * extension makes at most 500 calls an hour across its runs (HourlyQuota).
 */
final readonly class HttpFunctions implements HostNamespace
{
    private const int MOST_SECONDS = 5;
    private const int MOST_BYTES = 1024 * 1024;

    public function __construct(private HourlyQuota $quota) {}

    public function functions(): array
    {
        $functions = [];
        foreach (['get', 'post', 'put', 'patch', 'delete'] as $method) {
            $functions[] = new HostFunction(
                'http.' . $method,
                fn(Context $c, mixed $url, mixed $options = []): array => $this->request($c, strtoupper($method), $url, $options),
                1,
                2,
                \sprintf('http.%s(url, { query?, json?, body?, form?, headers?, timeout? }): a %s to a declared host; query a map added to the address, encoded; answers { status, headers, body, json, truncated } (the body cut at 1 MB says truncated: true, with no json); headers of one line each', $method, strtoupper($method)),
                'http',
                HostFunction::HTTP,
                writes: true,
            );
        }

        return $functions;
    }

    /**
     * @return array{status: int, headers: array<string, string>, body: string, json: mixed, truncated: bool}
     */
    private function request(Context $c, string $method, mixed $url, mixed $options): array
    {
        $url = Ops::text($url);
        $host = parse_url($url, PHP_URL_HOST);
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if (!\is_string($host) || $host === '') {
            // Not the address itself: a key in its query would reach the run log.
            throw new ScriptError('That is not an address with a host: write https://host/path.');
        }
        // Hosts are case-insensitive: API.Example.com is the api.example.com the extension declared.
        $host = strtolower($host);
        if (!\in_array($host, array_map(strtolower(...), $c->grant->hosts), true)) {
            throw new ScriptError(\sprintf('The extension may not call %s: declare the host in needs.http and enable it again.', $host));
        }
        if ($scheme !== 'https' && !(OutboundRequests::local(strtolower($host)) && OutboundRequests::development())) {
            throw new ScriptError('Calls out of the shop go over https.');
        }
        $options = \is_array($options) ? $options : [];
        $url = EncodingFunctions::withQuery($url, $options['query'] ?? null);
        $headers = [];
        foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $name => $value) {
            $name = (string) $name;
            $value = Ops::text($value);
            // A line break would start a header of its own, written by whoever gave the value.
            if (preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+$/', $name) !== 1 || preg_match('/[\r\n\0]/', $value) === 1) {
                throw new ScriptError(\sprintf('"%s" is not a header a request can send: a name of letters, digits and -, a value of one line.', mb_strimwidth($name, 0, 40, '…')));
            }
            $headers[$name] = $value;
        }
        $body = null;
        if (\array_key_exists('json', $options)) {
            $body = Ops::json($options['json']);
            $headers['Content-Type'] ??= 'application/json';
        } elseif (\is_array($options['form'] ?? null)) {
            $body = EncodingFunctions::query($options['form']);
            $headers['Content-Type'] ??= 'application/x-www-form-urlencoded';
        } elseif (isset($options['body'])) {
            $body = Ops::text($options['body']);
        }
        $timeout = isset($options['timeout']) ? min(self::MOST_SECONDS, max(1, (int) Ops::text($options['timeout']))) : self::MOST_SECONDS;
        // A call waits no longer than the run has left.
        $timeout = min((float) $timeout, $c->secondsLeft());
        $this->quota->take($c, HourlyQuota::HTTP, 'HTTP calls');

        $args = [
            'method' => $method,
            'headers' => $headers,
            'timeout' => $timeout,
            'limit_response_size' => self::MOST_BYTES,
            'user-agent' => 'OrillaCart extension ' . $c->grant->extension,
        ];
        if ($body !== null) {
            $args['body'] = $body;
        }
        $response = OutboundRequests::send($url, $args, allowLocal: true);
        if (is_wp_error($response)) {
            throw new ScriptFailure(ScriptFailure::UNAVAILABLE, \sprintf('%s did not answer: %s', $host, $response->get_error_message()));
        }
        $text = $c->text(wp_remote_retrieve_body($response));
        // A body cut at the most the shop reads says so: its JSON, cut too, is none.
        $length = wp_remote_retrieve_header($response, 'content-length');
        $truncated = \strlen($text) >= self::MOST_BYTES || (is_numeric($length) && (int) $length > \strlen($text));
        // `{}` in the answer stays a map, as the script would send it back.
        try {
            $json = $text === '' || $truncated ? null : Ops::fromJson($text);
        } catch (ScriptError) {
            $json = null;
        }
        if ($json !== null) {
            // What the decoded answer holds counts as the text did.
            $c->bytes($text);
        }
        $answered = [];
        foreach (wp_remote_retrieve_headers($response) as $name => $value) {
            $answered[strtolower((string) $name)] = \is_array($value) ? implode(', ', array_map(static fn(mixed $part): string => \is_scalar($part) ? (string) $part : '', $value)) : (\is_scalar($value) ? (string) $value : '');
        }

        return ['status' => (int) wp_remote_retrieve_response_code($response), 'headers' => $answered, 'body' => $text, 'json' => \is_array($json) || \is_scalar($json) || $json instanceof EmptyMap ? $json : null, 'truncated' => $truncated];
    }
}
