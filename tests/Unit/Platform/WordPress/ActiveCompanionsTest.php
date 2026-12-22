<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\WordPress\ActiveCompanions;
use PHPUnit\Framework\TestCase;

final class ActiveCompanionsTest extends TestCase
{
    private const string PLUGINS = __DIR__ . '/../../../Fixtures/Companions';

    protected function tearDown(): void
    {
        ActiveCompanions::pretend(null);
    }

    public function testAnActivePluginWithACompanionsManifestIsLoadedAndTheOthersAreLeftToWordPress(): void
    {
        ActiveCompanions::pretend(['orillacart/orillacart.php', 'hello.php', 'example/orillacart-example.php', 'akismet/akismet.php', '../example/orillacart-example.php']);

        $companions = ActiveCompanions::here('/var/www/plugins/orillacart/orillacart.php', '2.0.1', self::PLUGINS);

        self::assertSame(['example'], array_map(static fn(Companion $companion): string => $companion->name, $companions->loaded));
        self::assertSame([], $companions->refused);
    }

    public function testTheCoreFindsNoneWhereNoneIsActive(): void
    {
        ActiveCompanions::pretend(['orillacart/orillacart.php']);

        self::assertSame([], ActiveCompanions::here('/var/www/plugins/orillacart/orillacart.php', '2.0.1', self::PLUGINS)->loaded);
    }

    public function testACompanionOfAnotherSeriesIsRefusedWithWhyForTheAdminsNotice(): void
    {
        ActiveCompanions::pretend(['example/orillacart-example.php']);

        $companions = ActiveCompanions::here('/var/www/plugins/orillacart/orillacart.php', '2.1.0', self::PLUGINS);

        self::assertSame([], $companions->loaded);
        self::assertSame('example', $companions->refused[0]->companion);
    }
}
