<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** The last download on an existing grant cannot tell when the first one started (PLAN 1539). */
final class Version20270101170000 extends Migration
{
    public function getDescription(): string
    {
        return 'When each file of a paid order was first downloaded';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('download_grants', 'first_downloaded_at')) {
            $this->addSql('ALTER TABLE {prefix}download_grants ADD first_downloaded_at DATETIME DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}download_grants DROP first_downloaded_at');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
