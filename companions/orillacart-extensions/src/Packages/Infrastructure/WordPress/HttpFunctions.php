<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Web\Requests;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;

/**
 * `http`: calls out of the shop, to the hosts the extension declared and a manager granted, over HTTPS, with a
 * short timeout and a cap on the answer; to public addresses only, with no redirect followed (a 3xx is the answer,
 * and its location a host the extension must have declared too). Local names work in development only. A host that does not answer is an `unavailable` failure the script may
 * catch, and the shop's provider handling knows. A call waits at most what the run has left of its time, and an
 * extension makes at most 500 calls an hour across its runs (HourlyQuota).
 * Where the shop calls and how is Requests' to say.
 */
final readonly class HttpFunctions implements HostNamespace
{
    private const int MOST_SECONDS = 5;

    public function __construct(private HourlyQuota $quota, private Requests $web) {}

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
        $host = HostRules::calledHost($url, $c->grant->hosts);
        $options = HostRules::httpOptions('http.' . strtolower($method), $options);
        // What is sent is made no larger than the room the run has left (PLAN 1161).
        $url = EncodingFunctions::withQuery($url, $options['query'] ?? null, $c->room());
        [$headers, $body] = HostRules::httpSent($options, $c->room());
        $timeout = isset($options['timeout']) ? min(self::MOST_SECONDS, max(1, Ops::integer($options['timeout']))) : self::MOST_SECONDS;
        // A call waits no longer than the run has left.
        $timeout = min((float) $timeout, $c->secondsLeft());
        $this->quota->take($c, HourlyQuota::HTTP, 'HTTP calls');

        // Named, unless the script names itself.
        $named = array_any(array_keys($headers), static fn(string $name): bool => strtolower($name) === 'user-agent');
        try {
            $answer = $this->web->send($method, $url, $headers + ($named ? [] : ['User-Agent' => 'OrillaCart extension ' . $c->grant->extension]), $body, $timeout);
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage(), 0, $e);
        } catch (ProviderUnavailable $e) {
            throw new ScriptFailure(ScriptFailure::UNAVAILABLE, \sprintf('%s did not answer: %s', $host, $e->detail));
        }
        // A body cut at the most the shop reads says so: its JSON, cut too, is none.
        $text = $c->text($answer->body);
        $truncated = !$answer->whole;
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

        return ['status' => $answer->status, 'headers' => $answer->headers, 'body' => $text, 'json' => \is_array($json) || \is_scalar($json) || Ops::isMap($json) ? $json : null, 'truncated' => $truncated];
    }
}
