<?php

declare(strict_types=1);

namespace OrillaCart\Search\Domain;

/**
 * Which engine the shop searches with, and how it reaches OpenSearch. The database's tables are kept up to date
 * whichever engine searches, so the shop can fall back to them; OpenSearch answers shoppers once its index was
 * built (ready).
 */
final readonly class EngineSettings
{
    /**
     * @param string $host          where OpenSearch listens: "https://search.example.com:9200"
     * @param string $index         the index's name, so several shops can share one server
     * @param bool   $serverNetwork whether whoever runs the server saved this address (AddressRight::ServerNetwork):
     *                              it may then be on the server's own network. Any other address is called only
     *                              where it is a public one. Left out, it is not: forgetting it closes
     */
    public function __construct(
        public SearchEngine $engine = SearchEngine::Database,
        public string $host = '',
        public string $username = '',
        #[\SensitiveParameter]
        public string $password = '',
        public string $index = 'orillacart',
        public bool $ready = false,
        public bool $serverNetwork = false,
    ) {}

    /** What an index may be called: it is part of every address the shop asks OpenSearch at. */
    public static function isIndexName(string $name): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/D', $name) === 1;
    }

    public function searchesOpenSearch(): bool
    {
        return $this->engine === SearchEngine::OpenSearch && $this->ready && self::isIndexName($this->index);
    }

    public function indexesOpenSearch(): bool
    {
        return $this->engine === SearchEngine::OpenSearch && $this->host !== '' && self::isIndexName($this->index);
    }

    public function built(): self
    {
        return new self($this->engine, $this->host, $this->username, $this->password, $this->index, true, $this->serverNetwork);
    }
}
