<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Security\HoldsSecrets;
use OrillaCart\Platform\Security\SealedValues;
use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\Secrets;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Extension\TestAddOn;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Translations\Application\WordLists;
use PHPUnit\Framework\TestCase;

/** What an add-on keeps sealed follows the site's key as the shop's own does (design 84, PLAN 1310). */
final class AddOnSecretsTest extends TestCase
{
    private MemoryLogger $logger;
    private Secrets $secrets;

    private ?Registry $testAddOns = null;

    protected function setUp(): void
    {
        $this->testAddOns = TestAddOn::$registry;
        $this->logger = new MemoryLogger();
        $this->secrets = SiteSignatures::createSecrets();
    }

    /** The registry made here called the test site's add-on too. */
    protected function tearDown(): void
    {
        TestAddOn::$registry = $this->testAddOns;
    }

    public function testWhatAnEarlierKeySealedIsSealedAgainAndTheRestStays(): void
    {
        $lost = new Secrets(new Signatures('a salt this site never had'))->seal('gone');
        $current = $this->secrets->seal('new');
        $holder = $this->holder(['old' => $this->earlier()->seal('k3y'), 'new' => $current, 'lost' => $lost, 'none' => '']);
        $before = $this->sealed()->count();
        $sealed = $this->sealed($holder);

        self::assertSame([$before['stale'] + 1, $before['unreadable'] + 1], array_values($sealed->count()));
        self::assertNotSame($current, $holder->kept['old'], 'counting writes nothing');

        $sealed->reseal();

        self::assertTrue($this->secrets->sealedWithCurrentKey($holder->kept['old']));
        self::assertSame('k3y', $this->secrets->open($holder->kept['old']));
        self::assertSame([$current, $lost, ''], [$holder->kept['new'], $holder->kept['lost'], $holder->kept['none']]);
    }

    public function testOneThatFailsIsLoggedAndTheNextIsStillDone(): void
    {
        $broken = $this->holder(['a' => $this->earlier()->seal('k3y')], 'broken', true);
        $next = $this->holder(['a' => $this->earlier()->seal('k3y')], 'next');

        $this->sealed($broken, $next)->reseal();

        self::assertTrue($this->secrets->sealedWithCurrentKey($next->kept['a']));
        self::assertContains('broken', array_map(static fn(array $record): mixed => $record['context']['addOn'] ?? null, $this->logger->records));
    }

    private function earlier(): Secrets
    {
        return new Secrets(new Signatures(SiteSignatures::earlierSecrets(wp_salt('auth'))[0]));
    }

    private function sealed(HoldsSecrets ...$holders): SealedValues
    {
        $registrant = new class (array_values($holders)) implements Registrant {
            /** @param list<HoldsSecrets> $holders */
            public function __construct(private array $holders) {}

            public function register(Registry $registry): void
            {
                foreach ($this->holders as $holder) {
                    $registry->holdsSecrets($holder);
                }
            }
        };

        return new SealedValues(SiteWiring::get(EntityManagerInterface::class), $this->secrets, [], SiteWiring::get(Transactions::class), LoneRegistry::with($this->logger, [$registrant], words: static fn(): WordLists => SiteWiring::get(WordLists::class)), $this->logger);
    }

    /**
     * @param array<string, string> $kept
     *
     * @return HoldsSecrets&object{kept: array<string, string>}
     */
    private function holder(array $kept, string $id = 'acme', bool $breaks = false): HoldsSecrets
    {
        return new class ($kept, $id, $breaks) implements HoldsSecrets {
            /** @param array<string, string> $kept */
            public function __construct(public array $kept, private readonly string $id, private readonly bool $breaks) {}

            public function id(): string
            {
                return $this->id;
            }

            public function sealed(): array
            {
                return $this->kept;
            }

            public function replace(array $sealed): void
            {
                if ($this->breaks) {
                    throw new \RuntimeException('The table is gone.');
                }
                foreach ($sealed as $key => $value) {
                    $this->kept[(string) $key] = $value;
                }
            }
        };
    }
}
