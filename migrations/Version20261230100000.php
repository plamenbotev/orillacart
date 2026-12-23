<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** An invoice keeps the decimals it was issued in, so a later change of the shop's does not rewrite it (PLAN 1156). */
final class Version20261230100000 extends Migration
{
    public function getDescription(): string
    {
        return 'The decimals an invoice was issued in';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('invoices', 'decimals')) {
            $this->addSql('ALTER TABLE {prefix}invoices ADD decimals SMALLINT DEFAULT 2 NOT NULL, ADD shop_decimals SMALLINT DEFAULT 2 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}invoices DROP decimals, DROP shop_decimals');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
