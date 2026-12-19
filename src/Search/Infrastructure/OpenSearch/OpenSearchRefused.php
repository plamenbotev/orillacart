<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure\OpenSearch;

/**
 * OpenSearch answered and refused the request itself (400): the request is the shop's to fix, the server is up.
 * A search it refuses is answered by the database, without taking OpenSearch off the other searches as an outage
 * does (PLAN 1096).
 */
final class OpenSearchRefused extends OpenSearchUnavailable {}
