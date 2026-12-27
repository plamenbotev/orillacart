<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Whether the customer said that a withdrawal declared without logging in is theirs (WithdrawalProof). */
final class Version20270101090000 extends Migration
{
    public function getDescription(): string
    {
        return 'Whether a withdrawal was confirmed by email';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('returns', 'proof')) {
            $this->addSql('ALTER TABLE {prefix}returns ADD proof VARCHAR(10) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}returns DROP proof');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
