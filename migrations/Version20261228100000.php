<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Whose the settings of a payment method and of a carrier's shipping method are (Extension\SettingsHolder, PLAN 1326). */
final class Version20261228100000 extends Migration
{
    public function getDescription(): string
    {
        return 'Whose the settings of a payment method and a carrier are';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('payment_methods', 'settings_holder')) {
            $this->addSql("ALTER TABLE {prefix}payment_methods ADD settings_holder VARCHAR(120) DEFAULT '' NOT NULL");
        }
        if (!$this->hasColumn('carriers', 'method_settings_holder')) {
            $this->addSql("ALTER TABLE {prefix}carriers ADD method_settings_holder VARCHAR(120) DEFAULT '' NOT NULL");
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}payment_methods DROP settings_holder');
        $this->addSql('ALTER TABLE {prefix}carriers DROP method_settings_holder');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
