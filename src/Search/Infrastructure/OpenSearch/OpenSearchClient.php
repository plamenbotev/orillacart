<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure\OpenSearch;

use OrillaCart\Search\Domain\EngineSettings;
use OrillaCart\Shared\WordPress\OutboundRequests;

/**
 * Calls OpenSearch's REST API with the WordPress HTTP API, as JSON, with basic authentication when set. The request
 * goes through OutboundRequests, which calls a public address only and follows no redirect; it goes as it is only
 * to an address whoever runs the server saved (EngineSettings::$serverNetwork), which may be on the server's own
 * network. A search
 * waits briefly, as a shopper's page waits on it and the database answers instead; indexing and setting up the
 * index, done by workers and the admin, wait longer for a busy server.
 */
final readonly class OpenSearchClient
{
    /** Seconds a search waits for an answer. */
    public const int SEARCH_TIMEOUT = 2;
    /** Seconds anything else waits: a bulk write of a batch, creating the index. */
    public const int INDEX_TIMEOUT = 15;

    /**
     * @param array<mixed>|string|null $body    JSON to send, or NDJSON for _bulk
     * @param int|null                 $timeout seconds to wait; a search (…/_search) SEARCH_TIMEOUT, else INDEX_TIMEOUT
     *
     * @return array<mixed> the answer; empty for HEAD and 404 when $missingOk
     *
     * @throws OpenSearchUnavailable OpenSearchRefused for a request it refuses (failure())
     */
    public function request(EngineSettings $settings, string $method, string $path, array|string|null $body = null, bool $missingOk = false, ?int $timeout = null): array
    {
        $timeout ??= str_ends_with(rtrim($path, '/'), '/_search') ? self::SEARCH_TIMEOUT : self::INDEX_TIMEOUT;
        $headers = ['Content-Type' => \is_string($body) ? 'application/x-ndjson' : 'application/json'];
        if ($settings->username !== '') {
            $headers['Authorization'] = 'Basic ' . base64_encode($settings->username . ':' . $settings->password);
        }
        $arguments = ['method' => $method, 'headers' => $headers, 'timeout' => $timeout];
        if ($body !== null) {
            $arguments['body'] = \is_string($body) ? $body : (string) wp_json_encode($body);
        }
        $url = rtrim($settings->host, '/') . '/' . ltrim($path, '/');
        $response = $settings->serverNetwork ? wp_remote_request($url, $arguments) : OutboundRequests::send($url, $arguments);
        if ($response instanceof \WP_Error && $response->get_error_code() === OutboundRequests::REFUSED) {
            // Why is not repeated: it names what the address resolves to, which is the server's network's to know.
            throw new OpenSearchUnavailable(__('OpenSearch was not asked: the shop calls this address only where it can tell it is a public one. An address on the server\'s own network is saved by whoever runs the server; on a network of sites, that is the network\'s administrator.', 'orillacart'));
        }
        if ($response instanceof \WP_Error) {
            throw new OpenSearchUnavailable(\sprintf('OpenSearch could not be reached: %s', $response->get_error_message()));
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status === 404 && $missingOk) {
            return [];
        }
        $answer = json_decode(wp_remote_retrieve_body($response), true);
        if ($status < 200 || $status >= 300) {
            $reason = \is_array($answer) && \is_array($answer['error'] ?? null) && \is_string($answer['error']['reason'] ?? null) ? $answer['error']['reason'] : (string) wp_remote_retrieve_response_message($response);

            throw self::failure($status, $reason);
        }

        return \is_array($answer) ? $answer : [];
    }

    /**
     * What an answer that is not a success means, decided here alone: a 400 is a request OpenSearch refuses, the
     * shop's to fix (a page past the results it lists, a query it cannot run); any other status is the server's
     * failure, an outage while it lasts (busy, down, the index missing, the credentials refused).
     */
    public static function failure(int $status, string $reason): OpenSearchUnavailable
    {
        $message = \sprintf('OpenSearch answered %d: %s', $status, $reason);

        return $status === 400 ? new OpenSearchRefused($message) : new OpenSearchUnavailable($message);
    }
}
