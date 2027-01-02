<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A products import remembers whether its uploader might write HTML as it is: the job that writes its rows decides
 * by that, since nothing of the request that brought the file is left by then. An import from before cleans.
 */
final class Version20270102110000 extends Migration
{
    public function getDescription(): string
    {
        return 'Whether a products import keeps HTML as it is';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('product_imports', 'keeps_html')) {
            $this->addSql('ALTER TABLE {prefix}product_imports ADD keeps_html TINYINT(1) DEFAULT 0 NOT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}product_imports DROP keeps_html');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
