<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** What a parcel that crosses a customs border says of its goods (design 97, PLAN 1532). */
final class Version20270101160000 extends Migration
{
    public function getDescription(): string
    {
        return 'The products\' customs details, and the variations\' barcodes and part numbers';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('products', 'customs_code')) {
            $this->addSql('ALTER TABLE {prefix}products ADD customs_code VARCHAR(10) DEFAULT NULL, ADD origin_country VARCHAR(2) DEFAULT NULL, ADD customs_description VARCHAR(100) DEFAULT NULL, ADD no_barcode TINYINT DEFAULT 0 NOT NULL');
        }
        if (!$this->hasColumn('variations', 'barcode')) {
            $this->addSql('ALTER TABLE {prefix}variations ADD barcode VARCHAR(14) DEFAULT NULL, ADD part_number VARCHAR(70) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}products DROP customs_code, DROP origin_country, DROP customs_description, DROP no_barcode');
        $this->addSql('ALTER TABLE {prefix}variations DROP barcode, DROP part_number');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
