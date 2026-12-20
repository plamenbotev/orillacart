<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Shared\Persistence\Contention;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Runs inside wp-env. PLAN 1166: the settings are saved last in their transaction, and the commit can still fail
 * after WordPress wrote the option (the database gave the transaction up). WordPress's cache must not serve the
 * value the database never kept, for the rest of the request or, with a persistent cache, after it.
 */
final class SettingsCommitFailsTest extends RestTestCase
{
    public function testASaveWhoseCommitFailsLeavesTheSettingsAsTheyWere(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $settings = self::kernel()->container()->get(SettingsService::class);
        self::assertInstanceOf(SettingsService::class, $settings);
        $before = $settings->current();
        $connection = self::connection();
        // The database gives the transaction up once the option is written, as it does a deadlock's loser: what the
        // transaction wrote is gone, and its commit is refused.
        $giveUp = static function () use ($connection, $wpdb): void {
            try {
                $connection->executeStatement("SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213, MESSAGE_TEXT = 'Deadlock found when trying to get lock'");
            } catch (DriverException) {
                $wpdb->query('ROLLBACK');
            }
        };
        // A shop's first save adds the option; any later one updates it (PLAN 1222): the commit fails either way.
        add_action('add_option_' . OptionSettingsRepository::OPTION, $giveUp);
        add_action('update_option_' . OptionSettingsRepository::OPTION, $giveUp);
        try {
            $settings->consumerRules(($before->returnDays ?? 14) + 1, !$before->showLowestPrice);
            self::fail('The commit fails, and is not tried again.');
        } catch (Contention) {
        } finally {
            remove_action('add_option_' . OptionSettingsRepository::OPTION, $giveUp);
            remove_action('update_option_' . OptionSettingsRepository::OPTION, $giveUp);
        }

        $stored = $wpdb->get_var($wpdb->prepare('SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, OptionSettingsRepository::OPTION));
        self::assertSame($stored === null ? false : maybe_unserialize($stored), get_option(OptionSettingsRepository::OPTION), 'the option as the database keeps it');
        self::assertSame([$before->returnDays, $before->showLowestPrice], [$settings->current()->returnDays, $settings->current()->showLowestPrice]);
    }

    private static function connection(): Connection
    {
        $transactions = self::kernel()->container()->get(Transactions::class);
        self::assertInstanceOf(DoctrineTransactions::class, $transactions);
        $entities = new \ReflectionProperty(DoctrineTransactions::class, 'entityManager')->getValue($transactions);
        self::assertInstanceOf(EntityManagerInterface::class, $entities);

        return $entities->getConnection();
    }
}
