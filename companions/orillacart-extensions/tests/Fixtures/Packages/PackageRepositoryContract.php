<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageChangedMeanwhile;
use OrillaCartExtensions\Packages\Domain\PackageFile;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageState;
use PHPUnit\Framework\TestCase;

/** What every keeper of extensions does, the site's and the tests' alike (PLAN 1314). */
abstract class PackageRepositoryContract extends TestCase
{
    protected const string SLUG = 'contract_1314_a';
    protected const string OTHER = 'contract_1314_b';

    /** The repository as one more request has it: over the same extensions, holding none yet. */
    abstract protected function packages(): PackageRepository;

    abstract protected function inTransaction(\Closure $work): mixed;

    public function testAnExtensionIsReadAsItWasSaved(): void
    {
        $package = $this->saved();
        $package->enable(['http', 'assets'], ['http', 'assets'], $this->at('10:01'));
        $package->changeSettings(['z' => 'Ünïcode', 'a' => true, 'e' => ''], ['z'], $this->at('10:02'));
        $package->describe('', '1.1', $this->at('10:03'));
        $package->scheduleDue('hourly', 3600, $this->at('10:04'));
        $this->save($package);

        $read = $this->packages()->find(self::SLUG);

        self::assertNotNull($read);
        self::assertNotSame($package, $read);
        self::assertSame($package->values(), $read->values());
        self::assertSame([$package->id(), $package->revision()], [$read->id(), $read->revision()]);
        self::assertSame(PackageState::Enabled, $read->state());
        self::assertSame(['a.md' => 'Notes', 'main.ocs' => 'fn one() { return 1 }'], self::contents($read), 'by path');
        self::assertSame('2026-12-22T10:00:00+00:00', $read->files()[0]->updatedAt()->format(\DATE_ATOM));
        self::assertTrue($read->isSaved());
        self::assertNull($this->packages()->find(self::OTHER));
    }

    public function testFilesAreAddedChangedAndRemovedWithTheirExtension(): void
    {
        $package = $this->saved();
        $package->write('main.ocs', 'fn two() { return 2 }', $this->at('10:01'));
        $package->write('templates/box.html', '<p>box</p>', $this->at('10:01'));
        $package->removeFile('a.md', $this->at('10:01'));
        $this->save($package);

        $read = $this->packages()->find(self::SLUG);
        self::assertNotNull($read);
        self::assertSame(['main.ocs' => 'fn two() { return 2 }', 'templates/box.html' => '<p>box</p>'], self::contents($read));
    }

    public function testWhoeverReadItInARequestHasTheSameOneAndSeesWhatAnotherRequestSaved(): void
    {
        $this->saved();
        $packages = $this->packages();
        $mine = $packages->find(self::SLUG);
        self::assertNotNull($mine);
        self::assertSame(['a.md', 'main.ocs'], array_keys(self::contents($mine)));
        self::assertSame($mine, $packages->find(self::SLUG));
        self::assertContains($mine, $packages->all());

        $theirs = $this->packages()->find(self::SLUG);
        self::assertNotNull($theirs);
        $theirs->rename('Renamed');
        $theirs->write('b.md', 'More', $this->at('10:01'));
        $this->save($theirs);

        self::assertSame($mine, $packages->find(self::SLUG));
        self::assertSame('Renamed', $mine->name());
        self::assertSame(['a.md', 'b.md', 'main.ocs'], array_keys(self::contents($mine)));
    }

    public function testASaveOfACopyChangedMeanwhileIsRefused(): void
    {
        $this->saved();
        $packages = $this->packages();
        $mine = $packages->find(self::SLUG);
        $theirs = $this->packages()->find(self::SLUG);
        self::assertNotNull($mine);
        self::assertNotNull($theirs);
        $theirs->rename('Theirs');
        $this->save($theirs);
        $mine->rename('Mine');
        $mine->write('mine.md', 'Mine', $this->at('10:01'));

        try {
            $this->save($mine, $packages);
            self::fail('Their change was undone.');
        } catch (PackageChangedMeanwhile $e) {
            self::assertSame('orillacart_changed_meanwhile', $e->errorCode);
        }

        $now = $packages->find(self::SLUG);
        self::assertNotNull($now);
        self::assertSame(['Theirs', ['a.md', 'main.ocs']], [$now->name(), array_keys(self::contents($now))]);
    }

    public function testAChangeThatWasNotSavedIsNotGivenToTheNextToAsk(): void
    {
        $this->saved();
        $packages = $this->packages();
        $refused = $packages->find(self::SLUG);
        self::assertNotNull($refused);
        $refused->removeFile('a.md', $this->at('10:00'));

        $next = $packages->find(self::SLUG);
        self::assertNotNull($next);
        self::assertArrayHasKey('a.md', self::contents($next));
        $next->rename('Renamed');
        $this->save($next, $packages);

        $read = $this->packages()->find(self::SLUG);
        self::assertNotNull($read);
        self::assertSame(['a.md', 'main.ocs'], array_keys(self::contents($read)));
    }

    public function testASaveUndoneWithTheWorkAroundItIsAsItWasBefore(): void
    {
        $this->saved();
        $packages = $this->packages();
        try {
            $this->inTransaction(function () use ($packages): never {
                $package = $packages->find(self::SLUG);
                self::assertNotNull($package);
                $package->rename('Lost');
                $package->write('lost.md', 'Lost', $this->at('10:01'));
                $packages->save($package);
                self::assertSame('Lost', $packages->find(self::SLUG)?->name());

                throw new \DomainException('Refused.');
            });
        } catch (\DomainException) {
        }

        $package = $packages->find(self::SLUG);
        self::assertNotNull($package);
        self::assertSame(['Contract', ['a.md', 'main.ocs']], [$package->name(), array_keys(self::contents($package))]);
        $package->rename('Kept');
        $this->save($package, $packages);
        self::assertSame('Kept', $this->packages()->find(self::SLUG)?->name());
    }

    public function testASecondExtensionOfTheIdIsRefused(): void
    {
        $this->saved();
        $second = new Package(self::SLUG, 'Second', $this->at('10:00'));

        try {
            $this->save($second);
            self::fail('Two extensions have one id.');
        } catch (\Exception $e) {
            self::assertStringContainsStringIgnoringCase('duplicate', $e->getMessage());
        }
        self::assertSame('Contract', $this->packages()->find(self::SLUG)?->name());
    }

    public function testAllAreGivenByNameAndOneRemovedIsGone(): void
    {
        $this->saved();
        $other = new Package(self::OTHER, 'A contract', $this->at('10:00'));
        $this->save($other);
        $own = fn(): array => array_values(array_filter(array_map(static fn(Package $package): string => $package->slug(), $this->packages()->all()), static fn(string $slug): bool => \in_array($slug, [self::SLUG, self::OTHER], true)));
        self::assertSame([self::OTHER, self::SLUG], $own());

        $packages = $this->packages();
        $package = $packages->find(self::SLUG);
        self::assertNotNull($package);
        $this->inTransaction(static fn() => $packages->remove($package));

        self::assertNull($packages->find(self::SLUG));
        self::assertSame([self::OTHER], $own());
    }

    protected function saved(): Package
    {
        $package = new Package(self::SLUG, 'Contract', $this->at('10:00'));
        $package->write('main.ocs', 'fn one() { return 1 }', $this->at('10:00'));
        $package->write('a.md', 'Notes', $this->at('10:00'));
        $this->save($package);

        return $package;
    }

    protected function save(Package $package, ?PackageRepository $packages = null): void
    {
        $packages ??= $this->packages();
        $this->inTransaction(static fn() => $packages->save($package));
    }

    protected function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-22 ' . $time, new \DateTimeZone('UTC'));
    }

    /** @return array<string, string> */
    private static function contents(Package $package): array
    {
        return array_combine(array_map(static fn(PackageFile $file): string => $file->path(), $package->files()), array_map(static fn(PackageFile $file): string => $file->content(), $package->files()));
    }
}
