<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An API key is held to a staff role (design 78, PLAN 1048). The keys there are were made when a key was its maker
 * in full, by a shop manager: they are held to the Shop manager role, which is what they could do, less whatever
 * of WordPress itself an administrator's key reached. A key made from now on names its role.
 */
final class Version20261217100000 extends Migration
{
    public function getDescription(): string
    {
        return 'API keys: the staff role each is held to';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('api_keys')) {
            return;
        }
        // Each statement may run again after a run cut off halfway: a key is never made without a role, so one
        // without is one from before.
        if (!$this->hasColumn('api_keys', 'role')) {
            $this->addSql("ALTER TABLE {prefix}api_keys ADD role VARCHAR(60) DEFAULT '' NOT NULL");
        }
        $this->addSql("UPDATE {prefix}api_keys SET role = 'orillacart_shop_manager' WHERE role = ''");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}api_keys DROP role');
    }
}
