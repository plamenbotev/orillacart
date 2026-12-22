<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * Design 83: extensions no longer replace the shop's templates, so a file keeps no hash of the original it replaced.
 */
final class Version20261222100000 extends Migration
{
    public function getDescription(): string
    {
        return 'Extension files keep no override original';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasColumn('package_files', 'original_hash')) {
            $this->addSql('ALTER TABLE {prefix}package_files DROP original_hash');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}package_files ADD original_hash VARCHAR(16) DEFAULT NULL');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
