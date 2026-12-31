<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Whether an order's goods cross a customs border with import tax left to pay there (PLAN 1535). */
final class Version20270101140000 extends Migration
{
    public function getDescription(): string
    {
        return 'Whether import VAT and duties may be due when an order is delivered';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('orders', 'import_charges')) {
            $this->addSql('ALTER TABLE {prefix}orders ADD import_charges TINYINT DEFAULT 0 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}orders DROP import_charges');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
