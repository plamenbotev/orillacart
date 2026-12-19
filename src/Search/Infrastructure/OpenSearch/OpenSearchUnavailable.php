<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure\OpenSearch;

/**
 * OpenSearch could not be reached or failed the request; the message says what it answered. OpenSearchRefused is
 * the one failure that is not the server's: OpenSearchClient::failure() says which an answer is.
 */
class OpenSearchUnavailable extends \RuntimeException {}
