<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** The row a look for an add-on's record, and its making when there is none, holds until it is saved (RecordTurn). */
final class Version20261231130000 extends Migration
{
    public function getDescription(): string
    {
        return 'Turns at the add-ons\' records, so two that make one at the same moment make one';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('addon_record_turns')) {
            $this->addSql('CREATE TABLE {prefix}addon_record_turns (owner VARCHAR(88) NOT NULL, type VARCHAR(40) NOT NULL, PRIMARY KEY (owner, type)) DEFAULT CHARACTER SET utf8mb4');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE {prefix}addon_record_turns');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
