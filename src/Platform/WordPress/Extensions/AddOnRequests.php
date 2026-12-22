<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Web\Answer;
use OrillaCart\Extension\Web\Requests;
use OrillaCart\Shared\WordPress\OutboundRequests;

/** The add-ons' calls out, each through OutboundRequests, which says where the shop calls (design 84, PLAN 1310). */
final readonly class AddOnRequests implements Requests
{
    private const array METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public function send(string $method, string $url, array $headers = [], ?string $body = null, float $seconds = 10.0): Answer
    {
        $response = OutboundRequests::send($url, self::checked($method, $url, $headers) + [
            'timeout' => $seconds,
            'limit_response_size' => self::MOST_BYTES,
        ] + ($body === null ? [] : ['body' => $body]), allowLocal: true);
        if ($response instanceof \WP_Error) {
            throw new ProviderUnavailable(self::host($url), $response->get_error_message());
        }
        $text = wp_remote_retrieve_body($response);
        $length = wp_remote_retrieve_header($response, 'content-length');
        $answered = [];
        foreach (wp_remote_retrieve_headers($response) as $name => $value) {
            $answered[strtolower((string) $name)] = implode(', ', array_map(strval(...), array_filter(\is_array($value) ? $value : [$value], is_scalar(...))));
        }

        return new Answer((int) wp_remote_retrieve_response_code($response), $answered, $text, \strlen($text) < self::MOST_BYTES && !(is_numeric($length) && (int) $length > \strlen($text)));
    }

    /**
     * The method and headers as WordPress takes them.
     *
     * @param array<string, string> $headers
     *
     * @return array{method: string, headers: array<string, string>}
     */
    private static function checked(string $method, string $url, array $headers): array
    {
        if (!\in_array($method, self::METHODS, true)) {
            throw new \InvalidArgumentException(\sprintf('A call out is one of %s.', implode(', ', self::METHODS)));
        }
        if (strtolower((string) parse_url($url, \PHP_URL_SCHEME)) !== 'https' && !(OutboundRequests::local(self::host($url)) && OutboundRequests::development())) {
            throw new \InvalidArgumentException('Calls out of the shop go over https.');
        }
        foreach ($headers as $name => $value) {
            // Two lines would be a header the caller did not write, or the start of the body.
            if (preg_match('/^[A-Za-z0-9!#$%&\'*+.^_`|~-]+\z/', $name) !== 1 || preg_match('/[\x00-\x08\x0a-\x1f\x7f]/', $value) === 1) {
                throw new \InvalidArgumentException('A header has a name of letters, digits and hyphens, and a value of one line.');
            }
        }

        return ['method' => $method, 'headers' => $headers];
    }

    private static function host(string $url): string
    {
        return strtolower((string) parse_url($url, \PHP_URL_HOST));
    }
}
