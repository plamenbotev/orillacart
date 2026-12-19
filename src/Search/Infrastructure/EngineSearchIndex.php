<?php

declare(strict_types=1);

namespace OrillaCart\Search\Infrastructure;

use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Search\Domain\EngineSettingsRepository;
use OrillaCart\Search\Infrastructure\Doctrine\MysqlSearchIndex;
use OrillaCart\Search\Infrastructure\OpenSearch\OpenSearchIndex;
use OrillaCart\Search\Infrastructure\WordPress\IndexChanges;

/**
 * Keeps documents in the database's tables always (the fallback, and the facets' labels), and in OpenSearch too
 * when the shop chose it. When OpenSearch fails, the job fails and is built again later, both together. The
 * index's generation (IndexChanges) moves here alone, once both writes answered, failed or not: the database's
 * committed, OpenSearch's searchable (OpenSearchIndex::BULK). Moved before them, a listing made in between was kept
 * as the new generation's for a minute (PLAN 1100).
 */
final readonly class EngineSearchIndex implements SearchIndex
{
    public function __construct(
        private EngineSettingsRepository $settings,
        private MysqlSearchIndex $database,
        private OpenSearchIndex $openSearch,
    ) {}

    public function put(array $documents): void
    {
        if ($documents === []) {
            return;
        }
        try {
            $this->database->put($documents);
            if ($this->settings->load()->indexesOpenSearch()) {
                $this->openSearch->put($documents);
            }
        } finally {
            IndexChanges::record();
        }
    }

    public function productIds(): array
    {
        $ids = $this->database->productIds();
        if ($this->settings->load()->indexesOpenSearch()) {
            $ids = array_values(array_unique([...$ids, ...$this->openSearch->productIds()]));
        }

        return $ids;
    }

    public function remove(array $productIds): void
    {
        if ($productIds === []) {
            return;
        }
        try {
            $this->database->remove($productIds);
            if ($this->settings->load()->indexesOpenSearch()) {
                $this->openSearch->remove($productIds);
            }
        } finally {
            IndexChanges::record();
        }
    }
}
