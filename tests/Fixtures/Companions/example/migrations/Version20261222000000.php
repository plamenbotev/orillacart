<?php

declare(strict_types=1);

namespace CompanionExample\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

final class Version20261222000000 extends Migration
{
    public function getDescription(): string
    {
        return 'The example companion\'s notes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE {prefix}companion_example_notes (id INT AUTO_INCREMENT NOT NULL, text VARCHAR(100) NOT NULL, PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE {prefix}companion_example_notes');
    }
}
