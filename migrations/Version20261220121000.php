<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A refund keeps the id it is sent to its provider under, which now carries the site's mark as a payment's does: a
 * copy of the shop on the same PayPal account never gets this shop's answer for its own refund. Refunds sent before
 * keep none, and so the id they were sent with.
 */
final class Version20261220121000 extends Migration
{
    public function getDescription(): string
    {
        return 'Refunds: the id each is sent to its provider under';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasTable('refunds') && !$this->hasColumn('refunds', 'request_key')) {
            $this->addSql('ALTER TABLE {prefix}refunds ADD request_key VARCHAR(100) DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}refunds DROP request_key');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
