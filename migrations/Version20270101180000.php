<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Tells a job pushed again while it runs from one that was not, without taking its attempts back (PLAN 1557). */
final class Version20270101180000 extends Migration
{
    public function getDescription(): string
    {
        return 'The version of a job that its worker claimed';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('jobs', 'claimed_version')) {
            $this->addSql('ALTER TABLE {prefix}jobs ADD claimed_version INT DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}jobs DROP claimed_version');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
