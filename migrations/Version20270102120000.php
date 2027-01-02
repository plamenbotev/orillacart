<?php

declare(strict_types=1);

namespace OrillaCart\Migrations;

use Doctrine\DBAL\Schema\Schema;
use OrillaCart\Platform\Doctrine\Migration;

/**
 * A key says who holds it, an integration or an AI assistant, and opens that one's door only. A key from before is
 * an integration's, but for one an assistant's app connected with, which is the assistant's.
 */
final class Version20270102120000 extends Migration
{
    public function getDescription(): string
    {
        return 'Who holds an API key: an integration or an assistant';
    }

    public function up(Schema $schema): void
    {
        if (!$this->hasColumn('api_keys', 'holder')) {
            $this->addSql("ALTER TABLE {prefix}api_keys ADD holder VARCHAR(20) DEFAULT 'integration' NOT NULL");
        }
        // Said again at a second try, it changes nothing: a key an app connected with is always an assistant's.
        $this->addSql("UPDATE {prefix}api_keys SET holder = 'assistant' WHERE client IS NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE {prefix}api_keys DROP holder');
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
