<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Extension\Assistant\ToolCall;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedAssistantTool;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Infrastructure\Database\KeptValues;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;
use Symfony\Component\Clock\NativeClock;

/**
 * A tool listed as reading runs without anybody asked, and may keep notes: what the assistant told it stays among such
 * runs, and reaches no route, job or event of the extension's, which may send it out.
 */
final class ReadingNotesTest extends RestTestCase
{
    use ExtensionTablesInMySql;

    protected function tearDown(): void
    {
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/noted', nonce: true);
        parent::tearDown();
    }

    public function testWhatAReadingToolKeepsIsReadByReadingRunsAlone(): void
    {
        $this->actAs('administrator');
        $saved = $this->request('POST', '/addons/extensions', ['id' => 'noted', 'name' => 'Noted', 'files' => ['main.ocs' => <<<'OCS'
            extension "noted" { name: "Noted" }
            on person_erased fn() { return "nothing" }
            route POST "/keep" { who: public, limit: none } fn(request) {
              cache.set("shared", request.body.say, 600)
              return { ok: true }
            }
            route GET "/read" { who: public } fn(request) { return { told: cache.get("told"), made: cache.get("made"), shared: cache.get("shared") } }
            assistant_tool "noted_tell" {
              title: "Tell", description: "Keeps what it is told.", read_only: true
              input: { say: text }
              fn run(arguments, call) {
                cache.set("told", arguments.say, 600)
                cache.forget("shared")
                return { told: cache.get("told"), made: cache.remember("made", 600, fn() { return arguments.say }), shared: cache.get("shared") }
              }
            }
            assistant_tool "noted_change" {
              title: "Change", description: "Changes what is kept.", risk: "changes"
              input: { say: text }
              fn run(arguments, call) {
                cache.set("shared", arguments.say, 600)
                return { told: cache.get("told") }
              }
            }
            OCS]], nonce: true);
        self::assertLessThan(300, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        $enabled = $this->enableExtension('noted', []);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
        self::readScriptedRoutes();

        self::assertSame(['ok' => true], $this->data($this->request('POST', '/addons/x/noted/keep', ['say' => 'from the page'], nonce: true)));
        self::assertSame(['told' => 'ann@x.example', 'made' => 'ann@x.example', 'shared' => 'from the page'], $this->tool('noted_tell', 'ann@x.example'), 'it reads its notes, and what the extension keeps');
        self::assertSame(['told' => null, 'made' => null, 'shared' => 'from the page'], $this->data($this->request('GET', '/addons/x/noted/read')), 'a page of the extension\'s learns nothing of it');
        self::assertSame('ann@x.example', $this->tool('noted_tell', 'another')['made'] ?? null, 'the next reading run finds the note');

        self::assertSame(['told' => null], $this->tool('noted_change', 'asked for'), 'nor a tool the owner is asked about');
        self::assertSame('asked for', $this->data($this->request('GET', '/addons/x/noted/read'))['shared'] ?? null);

        new KeptValues($this->tables(), new NativeClock())->forgetAll();
        self::assertSame('third', $this->tool('noted_tell', 'third')['made'] ?? null, 'a person erased is forgotten there too');
    }

    /** @return array<array-key, mixed> */
    private function tool(string $name, string $say): array
    {
        $container = self::kernel()->container();
        foreach (OnTheSite::get(PackageService::class, $container)->loaded() as $loaded) {
            foreach ($loaded->manifest->all() as $declared) {
                if ($declared['kind'] === 'assistant_tool' && $declared['name'] === $name) {
                    $answer = new ScriptedAssistantTool($loaded, $declared, OnTheSite::get(ScriptRunner::class, $container))->run(['say' => $say], new ToolCall(1, null));
                    self::assertIsArray($answer);

                    return $answer;
                }
            }
        }
        self::fail('No tool ' . $name);
    }
}
