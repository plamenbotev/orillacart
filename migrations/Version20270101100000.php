<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Whether the customer asked for the order's downloads at once and accepted losing the right to withdraw (PLAN 1456). */
final class Version20270101100000 extends Migration
{
    public function getDescription(): string
    {
        return 'Whether an order\'s downloads were asked for at once';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('orders', 'downloads_now')) {
            $this->addSql('ALTER TABLE {prefix}orders ADD downloads_now TINYINT DEFAULT 0 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}orders DROP downloads_now');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
