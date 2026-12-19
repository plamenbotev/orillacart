<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * The places orders hold in the carriers' delivery slots, one row a slot and day (PLAN 1071): a place is taken by
 * a statement that checks the slot's limit as it adds, so two orders at once cannot both take the last one. The
 * orders there are hold theirs from the start: those not cancelled, failed or refunded, and not test orders.
 */
final class Version20261220100100 extends Migration
{
    public function getDescription(): string
    {
        return 'The places orders hold in delivery slots';
    }

    public function up(Schema $schema): void
    {
        if ($this->hasTable('delivery_bookings')) {
            return;
        }
        $this->addSql('CREATE TABLE {prefix}delivery_bookings (delivery_key VARCHAR(60) NOT NULL, day DATE NOT NULL, booked INT DEFAULT 0 NOT NULL, PRIMARY KEY (delivery_key, day)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql("INSERT INTO {prefix}delivery_bookings (delivery_key, day, booked) SELECT delivery_key, delivery_date, COUNT(*) FROM {prefix}orders WHERE delivery_key IS NOT NULL AND delivery_date IS NOT NULL AND status NOT IN ('cancelled', 'failed', 'refunded') AND test = 0 GROUP BY delivery_key, delivery_date");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE {prefix}delivery_bookings');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
