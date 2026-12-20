<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A shipment keeps its parcels' numbers apart, a line each, for the search by number (PLAN 1170): searched in the
 * parcels' JSON, the text matched the key "number", the links, and missed a number with a slash or letters past
 * ASCII, which JSON escapes. There are no shops with shipments yet, so none are filled in here.
 */
final class Version20261223100000 extends Migration
{
    public function getDescription(): string
    {
        return 'The shipments: their parcels\' numbers kept for the search';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('consignments') || $this->hasColumn('consignments', 'parcel_numbers')) {
            return;
        }
        $this->addSql('ALTER TABLE {prefix}consignments ADD parcel_numbers LONGTEXT NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}consignments DROP parcel_numbers');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
