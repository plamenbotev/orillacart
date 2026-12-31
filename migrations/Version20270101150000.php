<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** A payment still open at its provider when the shop could not keep the form (PLAN 1529). */
final class Version20270101150000 extends Migration
{
    public function getDescription(): string
    {
        return 'Remember payments whose forms could not be saved';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('payments', 'form_unavailable')) {
            $this->addSql('ALTER TABLE {prefix}payments ADD form_unavailable TINYINT(1) DEFAULT 0 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}payments DROP form_unavailable');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
