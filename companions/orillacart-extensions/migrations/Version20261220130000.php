<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The extensions' dates are indexed in UTC (PLAN 1087), as every moment is kept and compared. A moment a script
 * wrote with its zone ("2026-12-19T10:00:00+02:00", as time.now() writes one) was indexed at its own wall clock,
 * so a query compared it two hours off; it is indexed again here from the value kept beside it. Days and moments
 * written in UTC were right and stay as they are. Running it again changes nothing more.
 */
final class Version20261220130000 extends Migration
{
    public function getDescription(): string
    {
        return 'Extension values: moments written with a zone indexed in UTC';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('extension_values')) {
            return;
        }
        $moment = "JSON_UNQUOTE(JSON_EXTRACT(value, '$.v'))";
        $this->addSql(
            "UPDATE {prefix}extension_values SET value_date = CONVERT_TZ(STR_TO_DATE(LEFT({$moment}, 19), '%Y-%m-%dT%H:%i:%s'), SUBSTRING({$moment}, 20, 6), '+00:00')"
            . " WHERE value_date IS NOT NULL AND {$moment} REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}[+-][0-9]{2}:[0-9]{2}$'",
        );
    }

    public function down(Schema $schema): void
    {
        // The wall clocks they were indexed at before are not needed again: each is the same moment.
    }
}
