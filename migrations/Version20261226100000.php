<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * What add-ons keep (design 84, PLAN 1308): their records, and one row for each value that a query filters and sorts
 * by or that is a field of theirs on a product, an order or a customer. The script extensions kept theirs in tables of
 * their plugin before; only test sites have those, so they go and no data moves.
 */
final class Version20261226100000 extends Migration
{
    public function getDescription(): string
    {
        return 'The records and fields of add-ons';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('addon_records')) {
            $this->addSql('CREATE TABLE {prefix}addon_records (version INT DEFAULT 1 NOT NULL, id INT AUTO_INCREMENT NOT NULL, data JSON NOT NULL, owner VARCHAR(48) NOT NULL, product_id INT DEFAULT NULL, order_id INT DEFAULT NULL, customer_id INT DEFAULT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, type VARCHAR(40) NOT NULL, INDEX addon_record_type (owner, type, id), INDEX addon_record_product (product_id), INDEX addon_record_order (order_id), INDEX addon_record_customer (customer_id), PRIMARY KEY (id), CONSTRAINT FK_163E3BB64F36CE59 FOREIGN KEY (product_id) REFERENCES {prefix}products (id) ON DELETE CASCADE, CONSTRAINT FK_55A85568EB24764B FOREIGN KEY (order_id) REFERENCES {prefix}orders (id) ON DELETE CASCADE) DEFAULT CHARACTER SET utf8mb4');
        }
        if (!$this->hasTable('addon_fields')) {
            $this->addSql('CREATE TABLE {prefix}addon_fields (version INT DEFAULT 1 NOT NULL, id INT AUTO_INCREMENT NOT NULL, value_text VARCHAR(191) DEFAULT NULL, value_number NUMERIC(19, 4) DEFAULT NULL, value_date DATETIME DEFAULT NULL, value JSON DEFAULT NULL, owner VARCHAR(48) NOT NULL, kind VARCHAR(20) NOT NULL, record_id INT NOT NULL, field VARCHAR(60) NOT NULL, INDEX addon_field_text (owner, kind, field, value_text), INDEX addon_field_number (owner, kind, field, value_number), INDEX addon_field_date (owner, kind, field, value_date), UNIQUE INDEX addon_field_record (owner, kind, record_id, field), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        }
        foreach (['extension_values', 'extension_objects'] as $before) {
            if ($this->hasTable($before)) {
                $this->addSql("DROP TABLE {prefix}{$before}");
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE {prefix}addon_records');
        $this->addSql('DROP TABLE {prefix}addon_fields');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
