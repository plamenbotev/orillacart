<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use OrillaCart\Extension\Data\Tables;
use OrillaCart\Platform\WordPress\Extensions\KeptTables;
use OrillaCart\Platform\WordPress\Extensions\TableNames;
use OrillaCart\Platform\WordPress\Extensions\TablesNotReady;
use OrillaCart\Platform\WordPress\Extensions\TableSteps;
use PHPUnit\Framework\TestCase;

/** PLAN 1302: each step of an add-on's tables runs once, and is gone on with from where it stopped. */
final class TableStepsTest extends TestCase
{
    private const string PLUGIN = 'acme/acme.php';
    private const array STEPS = [1 => 'CREATE TABLE {rooms} (id INT)', 2 => 'ALTER TABLE {rooms} ADD name TEXT', 3 => 'ALTER TABLE {rooms} ADD floor INT'];

    /** @var list<string> */
    private array $ran = [];
    private KeptTables $kept;
    /** @var array<string, \Throwable> what the database answers, by a word of the statement */
    private array $fails = [];

    protected function setUp(): void
    {
        $this->kept = new KeptTables(self::PLUGIN);
    }

    public function testOnlyTheStepsNotRunYetRunAndEachOnce(): void
    {
        $this->runs([1 => self::STEPS[1]]);
        $this->runs(self::STEPS);
        $this->runs(self::STEPS);

        self::assertSame([
            'CREATE TABLE `wp_orillacart_addon_acme_rooms` (id INT) ENGINE=InnoDB',
            'ALTER TABLE `wp_orillacart_addon_acme_rooms` ADD name TEXT',
            'ALTER TABLE `wp_orillacart_addon_acme_rooms` ADD floor INT',
        ], $this->ran);
        self::assertTrue($this->kept->hasAll($this->tables(self::STEPS), self::PLUGIN));
        self::assertTrue($this->kept->hasAll($this->tables([1 => self::STEPS[1]]), self::PLUGIN), 'an older version put back works on');
        self::assertFalse($this->kept->hasAll($this->tables(self::STEPS), 'other/other.php'));
    }

    public function testAStepThatFailsStopsThereAndIsTriedAgainFromThere(): void
    {
        $this->fails = ['name TEXT' => new \RuntimeException('No room', 1114)];
        try {
            $this->runs(self::STEPS);
            self::fail('It failed.');
        } catch (TablesNotReady $e) {
            self::assertStringContainsString('step 2 failed: No room', $e->getMessage());
        }
        self::assertSame([2, 'No room', 1_000], [$this->kept->failed['step'] ?? null, $this->kept->failed['message'] ?? null, $this->kept->failed['at'] ?? null]);
        self::assertCount(1, $this->kept->done);
        self::assertNull($this->kept->running);
        self::assertCount(1, $this->ran, 'nothing after it ran');

        $this->fails = [];
        $this->runs(self::STEPS);

        self::assertNull($this->kept->failed);
        self::assertCount(3, $this->ran);
    }

    public function testAStepCutOffAfterItWasDoneIsNotAFailure(): void
    {
        $this->fails = ['CREATE TABLE' => new \RuntimeException('Table exists', 1050)];
        $this->kept = new KeptTables(self::PLUGIN, [], 1);
        $this->runs([1 => self::STEPS[1]]);
        self::assertCount(1, $this->kept->done);

        // A table of that name no run of this step made is a failure.
        $this->kept = new KeptTables(self::PLUGIN);
        $this->expectException(TablesNotReady::class);
        $this->runs([1 => self::STEPS[1]]);
    }

    public function testAStepChangedAfterItRanIsSeenButItsSpacesDoNotCount(): void
    {
        $this->runs([1 => self::STEPS[1]]);

        self::assertFalse($this->kept->hasChanged($this->tables([1 => "CREATE TABLE\n  {rooms}  (id INT)"])));
        self::assertTrue($this->kept->hasChanged($this->tables([1 => 'CREATE TABLE {rooms} (id BIGINT)'])));
    }

    public function testWhatIsKeptIsReadBackAndAnythingElseIsNot(): void
    {
        $kept = new KeptTables(self::PLUGIN, ['a'], 2, ['step' => 2, 'hash' => 'b', 'message' => 'No', 'at' => 5]);

        self::assertEquals(['acme' => $kept], KeptTables::all(['acme' => $kept->toOption(), 'other' => 'text', 7 => $kept->toOption()]));
        self::assertSame([], KeptTables::all(false));
    }

    /** @param array<int, string> $steps */
    private function runs(array $steps): void
    {
        $tables = $this->tables($steps);
        new TableSteps(function (string $sql): void {
            foreach ($this->fails as $word => $failure) {
                if (str_contains($sql, $word)) {
                    throw $failure;
                }
            }
            $this->ran[] = $sql;
        }, function (KeptTables $kept): void {
            $this->kept = $kept;
        }, 'ENGINE=InnoDB')->run($tables, TableNames::of($tables, 'wp_'), $this->kept, self::PLUGIN, 1_000);
    }

    /** @param array<int, string> $steps */
    private function tables(array $steps): Tables
    {
        return new Tables('acme', 'acme.php', $steps);
    }
}
