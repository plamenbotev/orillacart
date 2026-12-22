<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\Refusal;
use OrillaCart\Platform\WordPress\ActiveCompanions;
use PHPUnit\Framework\TestCase;

final class ActiveCompanionsTest extends TestCase
{
    private const string CORE = '/var/www/plugins/orillacart/orillacart.php';
    /** OrillaCart's own companions. */
    private const string OURS = __DIR__ . '/../../../../companions';
    /** Another company's plugin that says it is one. */
    private const string OTHERS = __DIR__ . '/../../../Fixtures/Companions';

    protected function tearDown(): void
    {
        ActiveCompanions::pretend(null);
    }

    public function testOrillaCartsOwnActiveCompanionIsLoadedAndTheOtherPluginsAreLeftToWordPress(): void
    {
        ActiveCompanions::pretend(['orillacart/orillacart.php', 'hello.php', 'orillacart-extensions/orillacart-extensions.php', 'akismet/akismet.php', '../orillacart-extensions/orillacart-extensions.php']);

        $companions = ActiveCompanions::here(self::CORE, '2.0.1', self::OURS);

        self::assertSame(['extensions'], array_map(static fn(Companion $companion): string => $companion->name, $companions->loaded));
        self::assertSame([], $companions->refused);
    }

    public function testAnotherCompanysPluginDoesNotJoinTheCoreHoweverWellItsManifestReads(): void
    {
        ActiveCompanions::pretend(['example/orillacart-example.php']);

        $companions = ActiveCompanions::here(self::CORE, '2.0.1', self::OTHERS);

        self::assertSame([], $companions->loaded);
        self::assertSame(['example', Refusal::NotOurs], [$companions->refused[0]->companion, $companions->refused[0]->refusal]);
        self::assertSame('', $companions->build(), 'the core\'s build, so its container, is the core\'s alone');
    }

    public function testTheNameOfOneOfOursDoesNotLetAnotherModuleIn(): void
    {
        self::assertFalse(new Companion('extensions', '/elsewhere/plugin.php', '2.0.0', 'CompanionExample\ExampleModule', '2.0')->isOurs());
    }

    public function testTheCoreFindsNoneWhereNoneIsActive(): void
    {
        ActiveCompanions::pretend(['orillacart/orillacart.php']);

        self::assertSame([], ActiveCompanions::here(self::CORE, '2.0.1', self::OURS)->loaded);
    }

    public function testACompanionOfAnotherSeriesIsRefusedWithWhyForTheAdminsNotice(): void
    {
        ActiveCompanions::pretend(['orillacart-extensions/orillacart-extensions.php']);

        $companions = ActiveCompanions::here(self::CORE, '2.1.0', self::OURS);

        self::assertSame([], $companions->loaded);
        self::assertSame(['extensions', Refusal::OtherCore], [$companions->refused[0]->companion, $companions->refused[0]->refusal]);
    }
}
