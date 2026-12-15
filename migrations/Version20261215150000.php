<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An agent's session may start as a cart (UCP's cart capability, PLAN 676), before a checkout is asked for.
 */
final class Version20261215150000 extends Migration
{
    public function getDescription(): string
    {
        return 'Agents\' sessions that are still carts';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasColumn('agent_checkouts', 'cart')) {
            return;
        }
        $this->addSql('ALTER TABLE {prefix}agent_checkouts ADD cart TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}agent_checkouts DROP cart');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
