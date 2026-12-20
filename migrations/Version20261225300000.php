<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A gift card's entries belong to a card that is there (PLAN 1189): the foreign key from an entry to its card, with
 * no ON DELETE, so a card that has entries, the record of its money, cannot be deleted from under them. The shop
 * never deletes a card; it switches one off. An entry whose card is gone already (only a test site can have one)
 * says nothing about any card's money, and goes first, or the key could not be made.
 */
final class Version20261225300000 extends Migration
{
    public function getDescription(): string
    {
        return 'Gift card entries: a foreign key to their card';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasTable('gift_card_entries') || !$this->hasTable('gift_cards') || $this->hasForeignKey('gift_card_entries', 'FK_A669FD3A45586520')) {
            return;
        }
        $this->addSql('DELETE e FROM {prefix}gift_card_entries e LEFT JOIN {prefix}gift_cards c ON c.id = e.card_id WHERE c.id IS NULL');
        $this->addSql('ALTER TABLE {prefix}gift_card_entries ADD CONSTRAINT FK_A669FD3A45586520 FOREIGN KEY (card_id) REFERENCES {prefix}gift_cards (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}gift_card_entries DROP FOREIGN KEY FK_A669FD3A45586520');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
