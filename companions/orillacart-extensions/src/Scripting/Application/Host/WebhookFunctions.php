<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Host;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use Psr\Clock\ClockInterface;

/**
 * `webhook.verify(request, secret, scheme)`: whether a route's request is the provider's, signed with the secret
 * the provider gave, in the way it signs: `stripe` (Stripe-Signature: t=…,v1=…), `standard` (Standard Webhooks, as
 * Svix sends them: webhook-id, webhook-timestamp, webhook-signature, or the svix- ones; the secret as whsec_…),
 * `github` (X-Hub-Signature-256: sha256=…). A timestamped signature older or newer than five minutes is no
 * match: an old request sent again proves nothing. Compared in constant time.
 */
final readonly class WebhookFunctions implements HostNamespace
{
    public const int TOLERANCE = 300;
    public const array SCHEMES = ['stripe', 'standard', 'github'];
    /**
     * The longest signature header read: a provider's is under a kilobyte. A longer one is no match, never split
     * into pieces that could take many times its size.
     */
    private const int MOST_HEADER = 8192;

    public function __construct(private ClockInterface $clock) {}

    public function functions(): array
    {
        return HostFunction::reading([
            new HostFunction('webhook.verify', fn(Context $c, mixed $request, mixed $secret, mixed $scheme): bool => $this->verify($request, Ops::text($secret), Ops::text($scheme), $c->now($this->clock->now())), 3, 3, 'webhook.verify(request, secret, "stripe"|"standard"|"github"): whether the route\'s request (or a gateway\'s notification) is signed with the secret as that provider signs (Standard Webhooks is Svix\'s and others\'); a signature more than five minutes from now is no match'),
        ]);
    }

    /** @param \DateTimeImmutable $now the run's moment: the clock's, or the one a test stands at */
    private function verify(mixed $request, string $secret, string $scheme, \DateTimeImmutable $now): bool
    {
        if (!\in_array($scheme, self::SCHEMES, true)) {
            throw new ScriptError(\sprintf('webhook.verify knows %s, not "%s": for another, crypto.hmac and crypto.equals check what it signs', implode(', ', self::SCHEMES), $scheme));
        }
        if (!\is_array($request) || !\is_string($request['raw'] ?? null) || !\is_array($request['headers'] ?? null)) {
            throw new ScriptError('webhook.verify takes the request a route was given, or a gateway\'s notification');
        }
        if ($secret === '') {
            return false;
        }
        $headers = [];
        foreach ($request['headers'] as $name => $value) {
            $headers[strtolower((string) $name)] = \is_scalar($value) ? (string) $value : '';
        }
        $body = $request['raw'];

        return match ($scheme) {
            'stripe' => $this->stripe($headers['stripe-signature'] ?? '', $body, $secret, $now),
            'standard' => $this->standard($headers, $body, $secret, $now),
            'github' => self::matches(hash_hmac('sha256', $body, $secret), self::after($headers['x-hub-signature-256'] ?? '', 'sha256=')),
        };
    }

    private function stripe(string $header, string $body, string $secret, \DateTimeImmutable $now): bool
    {
        $timestamp = null;
        $signatures = [];
        if (\strlen($header) > self::MOST_HEADER) {
            return false;
        }
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || !self::recent($timestamp, $now)) {
            return false;
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $body, $secret);
        foreach ($signatures as $signature) {
            if (self::matches($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, string> $headers */
    private function standard(array $headers, string $body, string $secret, \DateTimeImmutable $now): bool
    {
        $id = $headers['webhook-id'] ?? $headers['svix-id'] ?? '';
        $timestamp = $headers['webhook-timestamp'] ?? $headers['svix-timestamp'] ?? '';
        $signatures = $headers['webhook-signature'] ?? $headers['svix-signature'] ?? '';
        if ($id === '' || \strlen($signatures) > self::MOST_HEADER || !ctype_digit($timestamp) || !self::recent((int) $timestamp, $now)) {
            return false;
        }
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        if ($key === false) {
            return false;
        }
        $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $body, $key, true));
        $listed = preg_split('/\s+/', trim($signatures));
        foreach ($listed === false ? [] : $listed as $signature) {
            if (self::matches($expected, self::after($signature, 'v1,'))) {
                return true;
            }
        }

        return false;
    }

    private static function recent(int $timestamp, \DateTimeImmutable $now): bool
    {
        return abs($now->getTimestamp() - $timestamp) <= self::TOLERANCE;
    }

    private static function after(string $text, string $prefix): string
    {
        return str_starts_with($text, $prefix) ? substr($text, \strlen($prefix)) : '';
    }

    private static function matches(string $expected, string $given): bool
    {
        return $given !== '' && hash_equals($expected, $given);
    }
}
