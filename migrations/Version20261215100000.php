<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An order says where it came from when not from the shop's own pages alone (PLAN 669): the AI agent's platform
 * that prepared it, as "agent:host". Indexed with the day it was placed, for the list's filter and Home's count.
 */
final class Version20261215100000 extends Migration
{
    public function getDescription(): string
    {
        return 'Where an order came from';
    }

    public function up(Schema $schema): void
    {
        // Guarded, so a run cut off halfway goes on from where it stopped when it runs again.
        if (!$this->hasColumn('orders', 'source')) {
            $this->addSql('ALTER TABLE {prefix}orders ADD source VARCHAR(100) DEFAULT NULL');
        }
        if (!$this->hasIndex('orders', 'order_source')) {
            $this->addSql('CREATE INDEX order_source ON {prefix}orders (source, placed_at)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX order_source ON {prefix}orders');
        $this->addSql('ALTER TABLE {prefix}orders DROP source');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
