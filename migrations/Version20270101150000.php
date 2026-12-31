<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/** Who made each product and who answers for it in the EU (design 96, PLAN 1531). */
final class Version20270101150000 extends Migration
{
    public function getDescription(): string
    {
        return 'The products\' makers and their responsible persons in the EU';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('product_makers')) {
            $this->addSql('CREATE TABLE {prefix}product_makers (version INT DEFAULT 1 NOT NULL, id INT AUTO_INCREMENT NOT NULL, name VARCHAR(200) NOT NULL, address VARCHAR(500) NOT NULL, country VARCHAR(2) NOT NULL, contact VARCHAR(200) NOT NULL, responsible_id INT DEFAULT NULL, brand_ids JSON NOT NULL, category_ids JSON NOT NULL, makes_the_rest TINYINT NOT NULL, INDEX IDX_10A1EBA4602AD315 (responsible_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        }
        if (!$this->hasForeignKey('product_makers', 'FK_03E828D9BE95401B')) {
            $this->addSql('ALTER TABLE {prefix}product_makers ADD CONSTRAINT FK_03E828D9BE95401B FOREIGN KEY (responsible_id) REFERENCES {prefix}product_makers (id)');
        }
        if (!$this->hasColumn('products', 'maker_id')) {
            $this->addSql('ALTER TABLE {prefix}products ADD maker_id INT DEFAULT NULL, ADD responsible_id INT DEFAULT NULL, ADD safety_exemption VARCHAR(20) DEFAULT NULL');
        }
        if (!$this->hasIndex('products', 'IDX_FB6DDA7C68DA5EC3')) {
            $this->addSql('CREATE INDEX IDX_FB6DDA7C68DA5EC3 ON {prefix}products (maker_id)');
        }
        if (!$this->hasIndex('products', 'IDX_FB6DDA7C602AD315')) {
            $this->addSql('CREATE INDEX IDX_FB6DDA7C602AD315 ON {prefix}products (responsible_id)');
        }
        if (!$this->hasForeignKey('products', 'FK_4AF648C3C87DB149')) {
            $this->addSql('ALTER TABLE {prefix}products ADD CONSTRAINT FK_4AF648C3C87DB149 FOREIGN KEY (maker_id) REFERENCES {prefix}product_makers (id)');
        }
        if (!$this->hasForeignKey('products', 'FK_3219043098468B01')) {
            $this->addSql('ALTER TABLE {prefix}products ADD CONSTRAINT FK_3219043098468B01 FOREIGN KEY (responsible_id) REFERENCES {prefix}product_makers (id)');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}products DROP FOREIGN KEY FK_4AF648C3C87DB149');
        $this->addSql('ALTER TABLE {prefix}products DROP FOREIGN KEY FK_3219043098468B01');
        $this->addSql('DROP INDEX IDX_FB6DDA7C68DA5EC3 ON {prefix}products');
        $this->addSql('DROP INDEX IDX_FB6DDA7C602AD315 ON {prefix}products');
        $this->addSql('ALTER TABLE {prefix}products DROP maker_id, DROP responsible_id, DROP safety_exemption');
        $this->addSql('DROP TABLE {prefix}product_makers');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
