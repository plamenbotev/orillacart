<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

/**
 * An OpenSearch server in memory, behind WordPress's HTTP API (pre_http_request), for the integration tests on a
 * machine with no real one (PLAN 1126): what the shop's index asks of it, answered as OpenSearch answers. A _bulk
 * index replaces the document with its id, a delete of one that is not there answers 404 without an error, and a
 * _search lists what its query, sort, size and search_after name. Anything else it was not taught is refused with
 * 400, so a new kind of request shows here rather than passing unseen.
 */
final class FakeOpenSearchServer
{
    public const string HOST = 'http://opensearch.test:9200';

    /** @var array<string, array<string, array<mixed>>> documents by index, then id */
    public array $documents = [];
    /** @var list<string> each request, "METHOD /path" */
    public array $requests = [];
    private ?\Closure $filter = null;

    public function install(): void
    {
        $this->filter = function (mixed $preempt, mixed $arguments, mixed $url): mixed {
            if (!\is_string($url) || !str_starts_with($url, self::HOST . '/') || !\is_array($arguments)) {
                return $preempt;
            }
            $method = \is_string($arguments['method'] ?? null) ? $arguments['method'] : 'GET';
            $body = \is_string($arguments['body'] ?? null) ? $arguments['body'] : '';
            $path = (string) parse_url($url, PHP_URL_PATH);
            $this->requests[] = "{$method} {$path}";

            return $this->answer($method, $path, $body);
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
     * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: list<mixed>, filename: null}
     */
    private function answer(string $method, string $path, string $body): array
    {
        if ($method === 'POST' && $path === '/_bulk') {
            return self::reply(200, $this->bulk($body));
        }
        if ($method === 'POST' && preg_match('#^/([^/]+)/_search$#', $path, $index) === 1) {
            $query = json_decode($body, true);

            return \is_array($query) ? self::reply(200, $this->search(rawurldecode($index[1]), $query)) : self::refused('the search is not JSON');
        }

        return self::refused("the fake server was not taught {$method} {$path}");
    }

    /**
     * @return array<string, mixed>
     */
    private function bulk(string $body): array
    {
        $lines = array_values(array_filter(explode("\n", $body), static fn(string $line): bool => $line !== ''));
        $items = [];
        for ($at = 0; $at < \count($lines); ++$at) {
            $action = json_decode($lines[$at], true);
            if (!\is_array($action) || \count($action) !== 1) {
                throw new \LogicException('A _bulk line that is no action: ' . $lines[$at]);
            }
            $name = (string) array_key_first($action);
            $meta = \is_array($action[$name]) ? $action[$name] : [];
            $index = \is_string($meta['_index'] ?? null) ? $meta['_index'] : '';
            $id = \is_string($meta['_id'] ?? null) ? $meta['_id'] : '';
            if ($name === 'index') {
                $source = json_decode($lines[++$at] ?? '', true);
                if (!\is_array($source)) {
                    throw new \LogicException('An index action without its document.');
                }
                $created = !isset($this->documents[$index][$id]);
                $this->documents[$index][$id] = $source;
                $items[] = ['index' => ['_index' => $index, '_id' => $id, 'result' => $created ? 'created' : 'updated', 'status' => $created ? 201 : 200]];
            } elseif ($name === 'delete') {
                $found = isset($this->documents[$index][$id]);
                unset($this->documents[$index][$id]);
                $items[] = ['delete' => ['_index' => $index, '_id' => $id, 'result' => $found ? 'deleted' : 'not_found', 'status' => $found ? 200 : 404]];
            } else {
                throw new \LogicException("The fake server was not taught the _bulk action {$name}.");
            }
        }

        return ['took' => 1, 'errors' => false, 'items' => $items];
    }

    /**
     * The products' listing the index pages through: must_not of terms, sorted by one field ascending.
     *
     * @param array<mixed> $query
     *
     * @return array<string, mixed>
     */
    private function search(string $index, array $query): array
    {
        $documents = $this->documents[$index] ?? [];
        $not = \is_array($query['query'] ?? null) && \is_array($query['query']['bool'] ?? null) && \is_array($query['query']['bool']['must_not'] ?? null) ? $query['query']['bool']['must_not'] : [];
        foreach ($not as $clause) {
            $term = \is_array($clause) && \is_array($clause['term'] ?? null) ? $clause['term'] : [];
            foreach ($term as $field => $value) {
                $documents = array_filter($documents, static fn(array $source): bool => ($source[$field] ?? null) !== $value);
            }
        }
        $sort = \is_array($query['sort'] ?? null) && \is_array($query['sort'][0] ?? null) ? (string) array_key_first($query['sort'][0]) : 'product_id';
        uasort($documents, static fn(array $a, array $b): int => $a[$sort] <=> $b[$sort]);
        $after = \is_array($query['search_after'] ?? null) ? $query['search_after'][0] ?? null : null;
        if ($after !== null) {
            $documents = array_filter($documents, static fn(array $source): bool => $source[$sort] > $after);
        }
        $size = \is_int($query['size'] ?? null) ? $query['size'] : 10;
        $hits = [];
        foreach (\array_slice($documents, 0, $size, true) as $id => $source) {
            $hits[] = ['_index' => $index, '_id' => (string) $id, 'sort' => [$source[$sort]]];
        }

        return ['took' => 1, 'hits' => ['total' => ['value' => \count($documents), 'relation' => 'eq'], 'hits' => $hits]];
    }

    /**
     * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: list<mixed>, filename: null}
     */
    private static function refused(string $reason): array
    {
        return self::reply(400, ['error' => ['type' => 'illegal_argument_exception', 'reason' => $reason], 'status' => 400]);
    }

    /**
     * @param array<string, mixed> $answer
     *
     * @return array{headers: array<string, string>, body: string, response: array{code: int, message: string}, cookies: list<mixed>, filename: null}
     */
    private static function reply(int $status, array $answer): array
    {
        return ['headers' => ['content-type' => 'application/json'], 'body' => (string) json_encode($answer), 'response' => ['code' => $status, 'message' => $status === 200 ? 'OK' : 'Bad Request'], 'cookies' => [], 'filename' => null];
    }
}
