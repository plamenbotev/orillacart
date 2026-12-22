<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * What an add-on keeps may be a part of its own, such as a script extension's (design 84, PLAN 1314): the owner names the
 * add-on and the part. Script extensions were owners of a kind of their own before; only test sites have what they kept
 * so, and it goes.
 */
final class Version20261227100000 extends Migration
{
    public function getDescription(): string
    {
        return 'The records and fields of the parts of add-ons';
    }

    public function up(Schema $schema): void
    {
        foreach (['addon_records', 'addon_fields'] as $table) {
            $this->addSql("DELETE FROM {prefix}{$table} WHERE owner LIKE 'script:%'");
            $this->addSql("ALTER TABLE {prefix}{$table} CHANGE owner owner VARCHAR(88) NOT NULL");
        }
    }

    public function down(Schema $schema): void
    {
        foreach (['addon_records', 'addon_fields'] as $table) {
            $this->addSql("DELETE FROM {prefix}{$table} WHERE CHAR_LENGTH(owner) > 48");
            $this->addSql("ALTER TABLE {prefix}{$table} CHANGE owner owner VARCHAR(48) NOT NULL");
        }
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
