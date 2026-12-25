<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\SiteSignatures;
use OrillaCart\Shared\Security\Secrets;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabasePackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Packages\PackageRepositoryContract;
use Psr\Log\NullLogger;

/** The extensions in MySQL, to the same contract as the tests' (InMemoryPackageRepositoryTest). */
final class DatabasePackageRepositoryTest extends PackageRepositoryContract
{
    use ExtensionTablesInMySql;

    protected function packages(): PackageRepository
    {
        return new DatabasePackageRepository($this->tables(), new NullLogger());
    }

    /** Two pages opened together each count a failure (PLAN 1363): the second reads what the first saved. */
    public function testOneReadToBeChangedKeepsOthersWaiting(): void
    {
        $this->saved();
        $packages = $this->packages();
        $setting = static fn(string $name): string => \is_string($value = \constant($name)) ? $value : '';
        $another = new \wpdb($setting('DB_USER'), $setting('DB_PASSWORD'), $setting('DB_NAME'), $setting('DB_HOST'));
        $free = (string) $another->prepare('SELECT slug FROM %i WHERE slug = %s FOR UPDATE SKIP LOCKED', $this->tables()->database()->table('packages'), self::SLUG);

        $this->inTransaction(function () use ($packages, $another, $free): void {
            self::assertNotNull($packages->locked(self::SLUG));
            self::assertSame([], $another->get_col($free), 'held by the one who changes it');
        });

        self::assertSame([self::SLUG], $another->get_col($free), 'free once that ends');
    }

    public function testSettingsAreSealedAndFollowTheSitesKey(): void
    {
        $package = $this->saved();
        self::assertSame('', $this->sealed($package->id()), 'no settings, nothing to seal');
        $package->changeSettings(['key' => 'k3y-1314'], [], $this->at('10:01'));
        $this->save($package);
        self::assertStringNotContainsString('k3y-1314', $this->sealed($package->id()));

        // As after a change of the salts: sealed with the key before, `wp orillacart doctor --fix` seals it again.
        $earlier = new Secrets(new Signatures(SiteSignatures::earlierSecrets(wp_salt('auth'))[0]));
        $this->inTransaction(fn() => $this->tables()->replace([$package->id() => $earlier->seal('{"key":"k3y-1314"}')]));
        $sealed = $this->sealed($package->id());
        self::assertFalse(SiteSignatures::createSecrets()->sealedWithCurrentKey($sealed));
        $read = $this->packages()->find(self::SLUG);
        self::assertSame(['key' => 'k3y-1314'], $read?->settings());
        self::assertSame($package->revision() + 1, $read->revision(), 'a save of a copy read before is refused');
    }

    public function testSettingsNoKeyOpensStayUntilNewOnesAreSaved(): void
    {
        $package = $this->saved();
        $lost = new Secrets(new Signatures('a salt this site never had'))->seal('{"key":"gone"}');
        $this->inTransaction(fn() => $this->tables()->replace([$package->id() => $lost]));
        $logger = new MemoryLogger();
        $packages = new DatabasePackageRepository($this->tables(), $logger);

        $read = $packages->find(self::SLUG);
        self::assertNotNull($read);
        self::assertSame([], $read->settings());
        self::assertNotSame([], $logger->records);
        $read->rename('Renamed');
        $this->save($read, $packages);

        self::assertSame($lost, $this->sealed($package->id()));
    }

    private function sealed(int $id): string
    {
        return $this->tables()->sealed()[$id] ?? '';
    }
}
