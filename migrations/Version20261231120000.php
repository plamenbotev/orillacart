<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** PLAN 1182. Existing shops can read a report immediately, without waiting for a rebuild of every order. */
final class Version20261231120000 extends Migration
{
    public function getDescription(): string
    {
        return 'Daily sales for the reports and a covering index for the buyers of a period';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('report_orders')) {
            return;
        }
        if (!$this->hasIndex('report_orders', 'report_order_buyers')) {
            $this->addSql('CREATE INDEX report_order_buyers ON {prefix}report_orders (counted, currency, day, customer_key, total)');
        }
        if ($this->hasIndex('report_orders', 'report_order_day')) {
            $this->addSql('DROP INDEX report_order_day ON {prefix}report_orders');
        }
        $exists = $this->hasTable('report_daily_sales');
        if (!$exists) {
            $this->addSql('CREATE TABLE {prefix}report_daily_sales (currency VARCHAR(3) NOT NULL, day DATE NOT NULL, first_paid TINYINT NOT NULL, split_key VARCHAR(64) NOT NULL, payment VARCHAR(100) NOT NULL, country VARCHAR(2) NOT NULL, shipping VARCHAR(255) NOT NULL, source VARCHAR(100) NOT NULL, orders INT NOT NULL, items BIGINT NOT NULL, gross NUMERIC(29, 4) NOT NULL, discount NUMERIC(29, 4) NOT NULL, shipping_total NUMERIC(29, 4) NOT NULL, tax NUMERIC(29, 4) NOT NULL, total NUMERIC(29, 4) NOT NULL, PRIMARY KEY (currency, day, first_paid, split_key)) DEFAULT CHARACTER SET utf8mb4');
        }
        // The single insert is atomic. A retry after CREATE alone must still fill the empty table.
        if (!$exists || $this->connection->fetchOne('SELECT 1 FROM ' . $this->table('report_daily_sales') . ' LIMIT 1') === false) {
            $this->addSql('INSERT INTO {prefix}report_daily_sales (currency, day, first_paid, split_key, payment, country, shipping, source, orders, items, gross, discount, shipping_total, tax, total)
                SELECT currency, day, first_paid, SHA2(CONCAT_WS(\':\', HEX(payment), HEX(country), HEX(shipping), HEX(source)), 256) AS split_key,
                       payment, country, shipping, source, COUNT(*), SUM(items), SUM(gross), SUM(discount), SUM(shipping_total), SUM(tax), SUM(total)
                FROM {prefix}report_orders WHERE counted = 1
                GROUP BY currency, day, first_paid, split_key, payment, country, shipping, source');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE INDEX report_order_day ON {prefix}report_orders (counted, currency, day)');
        $this->addSql('DROP INDEX report_order_buyers ON {prefix}report_orders');
        $this->addSql('DROP TABLE {prefix}report_daily_sales');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
