<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/** PLAN 1349: an extension deleted between the reading of what runs and its run is not there, and breaks no page. */
final class DeletedWhileAskedTest extends TestCase
{
    public function testItIsUnavailableToWhoeverAsks(): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $clock = new MockClock('2026-12-23 12:00:00');
        $service = new PackageService(new InMemoryPackageRepository(), $scripts, $clock, new NullLogger(), new ImmediateTransactions());
        $program = $scripts->load("extension \"gone\" { name: \"Gone\" }\n", 'gone')->program();
        $loaded = new LoadedPackage('gone', 'Gone', PackageState::Enabled, $program, PackageManifest::of($program), static fn(): never => throw new PackageNotFound('gone'));
        $runner = new ScriptRunner($scripts, $service, new NullLogger(), new ImmediateTransactions(), $clock);

        try {
            $runner->run($loaded, 'm_1', [], static fn(mixed $answer): mixed => $answer);
            self::fail('It ran.');
        } catch (HandlerFailed $e) {
            self::assertSame(HandlerFailed::UNAVAILABLE, $e->kind);
        }
    }
}
