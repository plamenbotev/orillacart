<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * An order keeps what pricing it again needs (design 79, PLAN 1075): whether the shop set a line's unit price (a
 * manual order, an edit), which stands when a failed order is paid again whatever the catalog says since; and, of an
 * item a discount gave, whether it was the shopper's own item made free, which counts as bought for prices by
 * quantity. Orders kept before say neither: their prices follow the catalog, and their given items were added.
 */
final class Version20261220110000 extends Migration
{
    public function getDescription(): string
    {
        return 'Order lines: whether the shop set the unit price, and whether an item given was the shopper\'s own';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('order_lines')) {
            return;
        }
        // Each statement may run again after a run cut off halfway.
        if (!$this->hasColumn('order_lines', 'price_set')) {
            $this->addSql('ALTER TABLE {prefix}order_lines ADD price_set TINYINT DEFAULT 0 NOT NULL');
        }
        if (!$this->hasColumn('order_lines', 'given_own')) {
            $this->addSql('ALTER TABLE {prefix}order_lines ADD given_own TINYINT DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}order_lines DROP price_set, DROP given_own');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
