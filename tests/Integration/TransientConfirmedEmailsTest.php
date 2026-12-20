<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Checkout\Application\ConfirmedEmails;
use OrillaCart\Checkout\Infrastructure\WordPress\TransientConfirmedEmails;
use OrillaCart\Tests\Fixtures\Checkout\ConfirmedEmailsContract;

/** The confirmed emails as the site keeps them, to the same contract as the tests' (InMemoryConfirmedEmailsTest). */
final class TransientConfirmedEmailsTest extends ConfirmedEmailsContract
{
    protected function tearDown(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, '%orillacart_ce_' . self::KEY . '%'));
    }

    protected function emails(): ConfirmedEmails
    {
        return new TransientConfirmedEmails($this->clock);
    }
}
