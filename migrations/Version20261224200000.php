<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A request to hear an item is back counts how often the mail system refused its email, and is let go after the
 * third time (PLAN 1160): written read-only, the count was never saved, so a request whose email always bounced was
 * tried on every run for ever. Changed after it is made, it carries a version, as every such row does (design 79).
 */
final class Version20261224200000 extends Migration
{
    public function getDescription(): string
    {
        return 'The requests to hear an item is back: a version, as their refusals are counted';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('back_in_stock') || $this->hasColumn('back_in_stock', 'version')) {
            return;
        }
        $this->addSql('ALTER TABLE {prefix}back_in_stock ADD version INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}back_in_stock DROP version');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
