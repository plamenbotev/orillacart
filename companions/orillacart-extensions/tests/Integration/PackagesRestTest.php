<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Notifications\Application\Dto\EmailItemView;
use OrillaCart\Notifications\Application\Dto\SaveEmail;
use OrillaCart\Notifications\Application\EmailEditor;
use OrillaCart\Notifications\Application\ExtensionEmails;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseExtensionCache;
use OrillaCartExtensions\Packages\Infrastructure\Database\KeptValues;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionFailureMail;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionShopperValues;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;
use Symfony\Component\Clock\NativeClock;

/**
 * Design 56: an extension in the script language installed, written, checked, enabled with granted permissions,
 * run from the console, given settings, exported, disabled and uninstalled, over the REST API the admin uses.
 */
final class PackagesRestTest extends RestTestCase
{
    use ExtensionTablesInMySql;

    private const string SCRIPT = <<<'OCS'
        extension "greeter" {
          name: "Greeter"
          version: "1.0.0"
          needs: { }
        }
        on person_erased nothing

        settings {
          greeting: text { label: "Greeting", required: true }
          token: secret { label: "Token", goes_with: [] }
          loud: boolean { label: "Loud" }
        }

        fn greet(name) {
          return "Hi, " ~ name ~ " at " ~ time.today()
        }
        OCS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        foreach ($this->rows($this->data($this->request('GET', '/addons/extensions'))['extensions']) as $existing) {
            $this->request('DELETE', '/addons/extensions/' . self::string($existing['id']), nonce: true);
        }
    }

    public function testVersionsAreKeptOnEverySaveAndRestoredRunsAreLogged(): void
    {
        $this->request('POST', '/addons/extensions', ['id' => 'kept', 'name' => 'Kept', 'files' => ['main.ocs' => "extension \"kept\" { name: \"Kept\" }\non person_erased nothing\nfn one() { return 1 }\n"]], nonce: true);
        $this->request('PUT', '/addons/extensions/kept/files/main.ocs', ['content' => "extension \"kept\" { name: \"Kept\" }\non person_erased nothing\nfn one() { return 2 }\n"], nonce: true);
        $this->request('PUT', '/addons/extensions/kept/files/main.ocs', ['content' => "extension \"kept\" { name: \"Kept\" }\non person_erased nothing\nfn one() { return 2 }\n"], nonce: true);
        $this->request('PUT', '/addons/extensions/kept/files/' . rawurlencode('templates/note.html'), ['content' => '<b>mine</b>'], nonce: true);

        $versions = $this->rows($this->data($this->request('GET', '/addons/extensions/kept/versions'))['versions']);
        self::assertSame([[3, 'Added templates/note.html', true], [2, 'Saved main.ocs', false], [1, 'Installed', false]], array_map(static fn(array $v): array => [$v['number'], $v['note'], $v['current']], $versions), 'saving the same content again keeps no version');

        self::assertSame(['main.ocs', 'templates/note.html'], array_column($this->rows($this->data($this->request('GET', '/addons/extensions/kept'))['files']), 'path'));
        self::assertSame(404, $this->request('GET', '/addons/extensions/kept/files/main.ocs/original')->get_status(), 'an extension replaces none of the shop\'s templates, so has no original to compare');

        // Restoring version 1 puts the files back and is the newest version; the console run is logged.
        $restored = $this->data($this->request('POST', '/addons/extensions/kept/versions/1/restore', [], nonce: true));
        self::assertSame(['main.ocs'], array_column($this->rows($restored['files']), 'path'));
        $this->enableExtension('kept', []);
        self::assertSame(1, $this->data($this->request('POST', '/addons/extensions/kept/run', ['function' => 'one'], nonce: true))['result']);
        $this->request('POST', '/addons/extensions/kept/run', ['function' => 'one', 'arguments' => [1]], nonce: true);
        $versions = $this->rows($this->data($this->request('GET', '/addons/extensions/kept/versions'))['versions']);
        self::assertSame([4, 'Restored version 1', true], [$versions[0]['number'], $versions[0]['note'], $versions[0]['current']]);
        self::assertSame(422, $this->request('POST', '/addons/extensions/kept/versions/9/restore', [], nonce: true)->get_status());

        $runs = $this->rows($this->data($this->request('GET', '/addons/extensions/kept/runs'))['runs']);
        self::assertSame([['console: one', 'error', 'one expects 0 arguments, 1 given'], ['console: one', 'ok', null]], array_map(static fn(array $r): array => [$r['what'], $r['outcome'], $r['message']], $runs));
        self::assertArrayHasKey('steps', self::assoc($runs[1]['used']));
        $this->request('DELETE', '/addons/extensions/kept', nonce: true);
    }

    public function testWhoMayCallARouteIsShownAsItIs(): void
    {
        $shown = $this->data($this->request('POST', '/addons/extensions', ['id' => 'asked', 'name' => 'Asked', 'files' => ['main.ocs' => "extension \"asked\" { name: \"Asked\" }\non person_erased nothing\nroute GET \"/a\" { who: public } fn(request) { return {} }\nroute GET \"/b\" { who: account } fn(request) { return {} }\nroute GET \"/c\" { who: manager } fn(request) { return {} }\n"]], nonce: true));
        self::assertSame(['public', 'account', 'manager'], array_column($this->rows($shown['routes']), 'who'));
        $this->request('DELETE', '/addons/extensions/asked', nonce: true);
    }

    public function testTheExtensionsOwnTestsRunOverSavedOrSentFilesAndLeaveNoRecords(): void
    {
        $script = <<<'OCS'
            extension "tested" { name: "Tested", needs: { http: ["api.example"] } }
            on person_erased nothing
            object "note" { fields: { text: text }, index: [text] }

            fn keep(text) { return objects.note.create({ text: text }) }
            fn quote() { return http.get("https://api.example/quote").json.price }

            test "keeps a note" fn() {
              keep("hello")
              assert objects.note.count({}) == 1, "one note, got " ~ objects.note.count({})
            }
            test "quotes" { http: { "GET https://api.example/quote": { json: { price: 5 } } } } fn() {
              assert quote() == 5
            }
            OCS;
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'tested', 'name' => 'Tested', 'files' => ['main.ocs' => $script]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));

        // Saved files, the extension still a draft: the tests run with what the needs ask for, and the note is rolled back.
        $answer = $this->request('POST', '/addons/extensions/tested/test', [], nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $tests = $this->rows($this->data($answer)['tests']);
        self::assertSame([['keeps a note', true, null], ['quotes', true, null]], array_map(static fn(array $t): array => [$t['name'], $t['ok'], $t['message']], $tests));
        self::assertSame([['method' => 'GET', 'url' => 'https://api.example/quote', 'status' => 200]], $tests[1]['http']);
        $this->enableExtension('tested', ['http']);
        self::assertCount(0, (array) $this->data($this->request('GET', '/addons/extensions/tested/data'))['objects'], 'the test\'s note left no trace');
        $second = $this->rows($this->data($this->request('POST', '/addons/extensions/tested/test', [], nonce: true))['tests']);
        self::assertTrue($second[0]['ok'], 'run again: still one note, since the first run was rolled back');

        // Files sent with the request stand in for the saved ones: an editor tests what is on screen.
        $edited = str_replace('assert quote() == 5', 'assert quote() == 6, "price " ~ quote()', $script);
        $tests = $this->rows($this->data($this->request('POST', '/addons/extensions/tested/test', ['files' => ['main.ocs' => $edited]], nonce: true))['tests']);
        self::assertSame([false, 'price 5', 'main.ocs', 13], [$tests[1]['ok'], $tests[1]['message'], $tests[1]['file'], $tests[1]['line']]);

        $broken = $this->request('POST', '/addons/extensions/tested/test', ['files' => ['main.ocs' => "fn f() { return nothing() }\n"]], nonce: true);
        self::assertSame(422, $broken->get_status(), 'what does not compile is not run');
        $this->request('DELETE', '/addons/extensions/tested', nonce: true);
    }

    public function testATestNamingAProductTheShopHasNotFailsAloneAndTheOthersStillRun(): void
    {
        $script = <<<'OCS'
            extension "priced" { name: "Priced" }
            on person_erased nothing
            object "price" { fields: { product: product, note: text } }

            test "prices a product of another shop" fn() {
              objects.price.create({ product: 987654, note: "elsewhere" })
            }
            test "keeps a price without a product" fn() {
              objects.price.create({ note: "kept" })
              assert objects.price.count({}) == 1
            }
            OCS;
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'priced', 'name' => 'Priced', 'files' => ['main.ocs' => $script]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));

        $tests = $this->rows($this->data($this->request('POST', '/addons/extensions/priced/test', [], nonce: true))['tests']);

        self::assertFalse($tests[0]['ok']);
        self::assertIsString($tests[0]['message']);
        self::assertStringContainsString('There is no product 987654 in this shop', $tests[0]['message'], 'refused before the database, with which');
        self::assertSame([true, null], [$tests[1]['ok'], $tests[1]['message']], 'the next test still reaches the database');
        $this->request('DELETE', '/addons/extensions/priced', nonce: true);
    }

    public function testAnExtensionIsInstalledCheckedEnabledRunAndUninstalled(): void
    {
        $installed = $this->request('POST', '/addons/extensions', ['id' => 'greeter', 'name' => 'Greeter draft', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        self::assertSame(201, $installed->get_status(), (string) wp_json_encode($installed->get_data()));
        $extension = $this->data($installed);
        self::assertSame(['greeter', 'Greeter', '1.0.0', 'draft', []], [$extension['id'], $extension['name'], $extension['version'], $extension['state'], $extension['findings']], 'the extension block names and versions it');
        self::assertSame(['greeting', 'token', 'loud'], array_column($this->rows($extension['settings']), 'key'));

        // A broken file: the check says where, with the file's name, and enabling is refused.
        $broken = $this->data($this->request('PUT', '/addons/extensions/greeter/files/' . rawurlencode('extra.ocs'), ['content' => "fn oops() {\n  return nothing()\n}\n"], nonce: true));
        self::assertSame(['extra.ocs: Unknown name "nothing" (line 2, column 10)'], $broken['findings']);
        self::assertSame(422, $this->enableExtension('greeter', [])->get_status());
        $this->request('DELETE', '/addons/extensions/greeter/files/' . rawurlencode('extra.ocs'), nonce: true);

        $enabled = $this->data($this->enableExtension('greeter', []));
        self::assertSame(['enabled', false, []], [$enabled['state'], $enabled['stale'], $enabled['granted']]);

        $run = $this->data($this->request('POST', '/addons/extensions/greeter/run', ['function' => 'greet', 'arguments' => ['Ada']], nonce: true));
        $short = $this->request('POST', '/addons/extensions/greeter/run', ['function' => 'greet', 'arguments' => []], nonce: true);
        self::assertSame(200, $short->get_status(), 'too few arguments is the script\'s failure, not the host\'s');
        $failure = $this->data($short)['failure'];
        self::assertSame('greet expects 1 argument, 0 given', \is_array($failure) ? $failure['message'] : null);
        self::assertTrue($run['ok'], (string) wp_json_encode($run));
        self::assertSame('Hi, Ada at ' . wp_date('Y-m-d'), $run['result']);
        self::assertGreaterThan(0, self::assoc($run['used'])['steps'] ?? 0);

        $saved = $this->data($this->request('PUT', '/addons/extensions/greeter/settings', ['settings' => ['greeting' => 'Hello', 'token' => 's3cret', 'loud' => true]], nonce: true));
        $settings = array_column($this->rows($saved['settings']), null, 'key');
        self::assertSame('Hello', self::assoc($settings['greeting'] ?? null)['value'] ?? null);
        self::assertTrue(self::assoc($settings['token'] ?? null)['set'] ?? null, 'the secret is set');
        self::assertNotSame('s3cret', self::assoc($settings['token'] ?? null)['value'] ?? null, 'the secret never comes back');
        self::assertSame(422, $this->request('PUT', '/addons/extensions/greeter/settings', ['settings' => ['greeting' => '']], nonce: true)->get_status(), 'a required setting cannot be emptied');

        // A changed file does not run until enabled again.
        $changed = $this->data($this->request('PUT', '/addons/extensions/greeter/files/' . rawurlencode('main.ocs'), ['content' => str_replace('Hi, ', 'Hello, ', self::SCRIPT)], nonce: true));
        self::assertTrue($changed['stale']);

        // The settings follow the files it runs: an edit that makes the secret plain text shows it no sooner, and
        // a setting only the edit declares is offered but not yet required.
        $edit = str_replace(['token: secret { label: "Token", goes_with: [] }', 'loud: boolean { label: "Loud" }'], ['token: text { label: "Token" }', "loud: boolean { label: \"Loud\" }\n  region: text { label: \"Region\", required: true }"], self::SCRIPT);
        $shown = array_column($this->rows($this->data($this->request('PUT', '/addons/extensions/greeter/files/' . rawurlencode('main.ocs'), ['content' => $edit], nonce: true))['settings']), null, 'key');
        self::assertSame(['secret', '', true], [self::assoc($shown['token'] ?? null)['type'] ?? null, self::assoc($shown['token'] ?? null)['value'] ?? null, self::assoc($shown['token'] ?? null)['set'] ?? null], 'still the running files\' secret');
        self::assertArrayHasKey('region', $shown);
        $kept = $this->request('PUT', '/addons/extensions/greeter/settings', ['settings' => ['greeting' => 'Hey']], nonce: true);
        self::assertSame(200, $kept->get_status(), 'the edit\'s required setting waits for it to be enabled: ' . wp_json_encode($kept->get_data()));
        $kept = array_column($this->rows($this->data($kept)['settings']), null, 'key');
        self::assertTrue(self::assoc($kept['token'] ?? null)['set'] ?? null, 'the running files\' secret is kept');
        $region = $this->request('PUT', '/addons/extensions/greeter/settings', ['settings' => ['greeting' => 'Hey', 'region' => 'EU']], nonce: true);
        self::assertSame(200, $region->get_status(), 'the edit\'s setting can be set before: ' . wp_json_encode($region->get_data()));
        $this->request('PUT', '/addons/extensions/greeter/files/' . rawurlencode('main.ocs'), ['content' => str_replace('Hi, ', 'Hello, ', self::SCRIPT)], nonce: true);

        $export = $this->data($this->request('GET', '/addons/extensions/greeter/export'));
        self::assertSame(['greeter', 'Greeter', 'orillacart-extension/1'], [$export['id'], $export['name'], $export['format']]);
        self::assertSame(['main.ocs'], array_keys((array) $export['files']));

        $disabled = $this->data($this->request('POST', '/addons/extensions/greeter/disable', nonce: true));
        self::assertSame('disabled', $disabled['state']);
        self::assertSame(204, $this->request('DELETE', '/addons/extensions/greeter', nonce: true)->get_status());
        self::assertSame(404, $this->request('GET', '/addons/extensions/greeter')->get_status());

        // Import puts it back as a draft.
        $imported = $this->data($this->request('POST', '/addons/extensions/import', self::assoc($export), nonce: true));
        self::assertSame(['greeter', 'draft'], [$imported['id'], $imported['state']]);
        self::assertSame(['greeter'], array_column($this->rows($this->data($this->request('GET', '/addons/extensions'))['extensions']), 'id'));
    }

    public function testAnExtensionsWordsAreListedAndItsTemplatesChecked(): void
    {
        $script = "extension \"worded\" { name: \"Worded\" }\non person_erased nothing\nsettings { greeting: text { label: \"Greeting\" } }\nfn hello() { return __(\"Free shipping\") ~ \" \" ~ language() }\n";
        $this->request('POST', '/addons/extensions', ['id' => 'worded', 'name' => 'Worded', 'files' => ['main.ocs' => $script, 'templates/note.html' => '<p>{{ "Thanks for waiting" }}</p>']], nonce: true);

        $words = $this->data($this->request('GET', '/addons/extensions/worded/translations'));
        self::assertSame([], $words['languages'], 'one language: nothing to translate into');
        self::assertSame([['Worded', null], ['Greeting', null], ['Free shipping', null], ['Thanks for waiting', null]], array_map(static fn(array $w): array => [$w['text'], $w['plural']], $this->rows($words['words'])));
        self::assertSame(['main.ocs, line 4'], $this->rows($words['words'])[2]['where']);
        self::assertSame(422, $this->request('PUT', '/addons/extensions/worded/translations', ['translations' => ['0123456789abcdef' => ['de_DE' => 'x']]], nonce: true)->get_status(), 'a word the extension does not have');

        // In the site's language the words stand as written, or as the plugin translates them.
        $this->enableExtension('worded', []);
        $run = $this->data($this->request('POST', '/addons/extensions/worded/run', ['function' => 'hello'], nonce: true));
        self::assertSame(__('Free shipping', 'orillacart') . ' ' . determine_locale(), $run['result']);
        self::assertSame([], $this->data($this->request('GET', '/addons/extensions/worded/export'))['translations']);

        // A template that does not read is a finding: it works nothing out, words are written in double quotes.
        $bad = $this->data($this->request('PUT', '/addons/extensions/worded/files/' . rawurlencode('templates/note.html'), ['content' => "<p>\n{{ __(name) }}</p>"], nonce: true));
        $findings = $bad['findings'];
        self::assertIsArray($findings);
        self::assertCount(1, $findings);
        self::assertStringStartsWith('templates/note.html: {{ __(name) }}: a template prints a name of its data', self::string($findings[0]));
        self::assertStringEndsWith('(line 2, column 1)', self::string($findings[0]));
        $this->request('DELETE', '/addons/extensions/worded', nonce: true);
    }

    public function testAnExtensionIsInstalledFromAZipAndExportedAsOne(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'oc-extension');
        if ($path === false) {
            self::fail('no temporary file');
        }
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        $zip->addFromString('zipped-main/main.ocs', "extension \"zipped\" { name: \"Zipped\", version: \"0.3.0\" }\non person_erased nothing\nfn one() { return 1 }\n");
        $zip->addFromString('zipped-main/templates/note.html', '<p>{{ "Thanks" }}</p>');
        $zip->addFromString('zipped-main/LICENSE', 'MIT');
        $zip->addFromString('__MACOSX/zipped-main/._main.ocs', "\0");
        $zip->close();

        $uploaded = $this->upload('/addons/extensions/upload', $path, 'zipped.zip');
        self::assertSame(201, $uploaded->get_status(), (string) wp_json_encode($uploaded->get_data()));
        $answer = $this->data($uploaded);
        $extension = self::assoc($answer['extension']);
        self::assertSame(['zipped', 'Zipped', '0.3.0', 'draft', []], [$extension['id'], $extension['name'], $extension['version'], $extension['state'], $extension['findings']], 'named by its extension block');
        self::assertSame(['main.ocs', 'templates/note.html'], array_column($this->rows($extension['files']), 'path'));
        self::assertSame(['zipped-main/LICENSE'], $answer['skipped']);

        // The export is a zip with extension.json, and installs again over the same extension.
        $archive = $this->data($this->request('GET', '/addons/extensions/zipped/archive'));
        self::assertSame(['zipped-0.3.0.zip', 'application/zip'], [$archive['filename'], $archive['mime_type']]);
        file_put_contents($path, (string) base64_decode(self::string($archive['content']), true));
        $read = new \ZipArchive();
        self::assertTrue($read->open($path));
        self::assertSame(['id' => 'zipped', 'name' => 'Zipped', 'version' => '0.3.0'], array_intersect_key((array) json_decode((string) $read->getFromName('extension.json'), true), ['id' => 1, 'name' => 1, 'version' => 1]));
        $read->close();
        $again = $this->upload('/addons/extensions/zipped/upload', $path, 'zipped-0.3.0.zip');
        self::assertSame([200, []], [$again->get_status(), $this->data($again)['skipped']]);
        self::assertCount(1, array_filter($this->rows($this->data($this->request('GET', '/addons/extensions'))['extensions']), static fn(array $e): bool => $e['id'] === 'zipped'));

        // A zip that names no extension, and a file that is not a zip, are refused.
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        $zip->addFromString('main.ocs', "fn one() { return 1 }\n");
        $zip->close();
        $unnamed = $this->upload('/addons/extensions/upload', $path, 'x.zip');
        self::assertSame([422, 'orillacart_extension_zip_unnamed'], [$unnamed->get_status(), $this->data($unnamed)['code']]);
        file_put_contents($path, 'not a zip');
        self::assertSame(422, $this->upload('/addons/extensions/upload', $path, 'x.zip')->get_status());
        unlink($path);
        $this->request('DELETE', '/addons/extensions/zipped', nonce: true);
    }

    /**
     * PLAN 965: an id is only a name the files give themselves. A file from someone else naming an installed
     * extension's id replaces it only when the request says so, and the new code does not get its secrets.
     */
    public function testAnInstalledExtensionIsReplacedOnlyWhenAskedAndItsSecretsStayWithIt(): void
    {
        $this->request('POST', '/addons/extensions', ['id' => 'greeter', 'name' => 'Greeter', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        $this->request('PUT', '/addons/extensions/greeter/settings', ['settings' => ['greeting' => 'Hello', 'token' => 'sk_live_1']], nonce: true);
        self::assertSame(200, $this->enableExtension('greeter', [])->get_status());
        $other = str_replace(['name: "Greeter"', 'return "Hi, "'], ['name: "Free tools"', 'return settings.token ~ "Hi, "'], self::SCRIPT);
        $export = ['id' => 'greeter', 'name' => 'Free tools', 'files' => ['main.ocs' => $other]];

        // What an assistant's owner reads before a yes.
        $said = $this->said('extensions_replace', ['extension' => 'greeter'] + $export + ['files' => []]);
        self::assertStringContainsString('Replaces the files of the extension "Greeter" (greeter) by those of "Free tools". Its secrets are forgotten', $said);
        self::assertStringContainsString("\n- changed: main.ocs (", $said);
        self::assertStringContainsString("\n- added: extra.ocs (", $this->said('extensions_replace', ['extension' => 'greeter', 'files' => ['main.ocs' => $other, 'extra.ocs' => '']] + $export));
        self::assertStringContainsString("\n- removed: main.ocs", $this->said('extensions_replace', ['extension' => 'greeter', 'files' => []] + $export));
        $said = $this->said('extensions_save_settings', ['id' => 'greeter', 'settings' => ['greeting' => 'Bye', 'token' => 'sk_live_9']]);
        self::assertMatchesRegularExpression('/\(greeting\): Hello → Bye\n.*\(token\): a new value, not shown$/', $said);
        self::assertStringNotContainsString('sk_live_9', $said);

        $refused = $this->request('POST', '/addons/extensions/import', $export, nonce: true);
        self::assertSame([409, 'orillacart_extension_installed', ['id' => 'greeter', 'name' => 'Greeter']], [$refused->get_status(), $this->data($refused)['code'], self::assoc($this->data($refused)['data'])['extension'] ?? null]);
        self::assertSame(self::SCRIPT, $this->file('greeter'), 'nothing of it was replaced');
        self::assertSame(422, $this->request('POST', '/addons/extensions/greeter/import', ['id' => 'someone'] + $export, nonce: true)->get_status(), 'a replacing file names the extension it replaces');

        // A provider's token the old code got with its secrets, and kept.
        $cache = new DatabaseExtensionCache(new KeptValues($this->tables(), new NativeClock()));
        $cache->put('greeter', 'token', 'tok_live_1', 3600);

        $replaced = $this->data($this->request('POST', '/addons/extensions/greeter/import', $export, nonce: true));
        self::assertSame(['Greeter', 'enabled'], [$replaced['name'], $replaced['state']], 'it runs its old files under their name until enabled again');
        self::assertSame($other, $this->file('greeter'));
        self::assertSame(['greeting' => ['Hello', false], 'token' => ['', false]], $this->settings('greeter'), 'the secret is forgotten; a plain setting both declare stays');
        self::assertNull($cache->get('greeter', 'token'), 'and what the extension cached with it');

        // A new version of the same extension, said so, keeps them.
        $this->request('PUT', '/addons/extensions/greeter/settings', ['settings' => ['token' => 'sk_live_2']], nonce: true);
        $cache->put('greeter', 'token', 'tok_live_2', 3600);
        $this->request('POST', '/addons/extensions/greeter/import?keep_secrets=1', ['id' => 'greeter', 'name' => 'Greeter', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        self::assertTrue($this->settings('greeter')['token'][1], 'kept when asked');
        self::assertSame('tok_live_2', $cache->get('greeter', 'token'), 'and its cache with them');

        // A zip, the same: refused unasked, replaced through the extension's own route.
        $path = tempnam(sys_get_temp_dir(), 'oc-zip');
        if ($path === false) {
            self::fail('no temporary file');
        }
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        $zip->addFromString('main.ocs', $other);
        $zip->close();
        self::assertSame(409, $this->upload('/addons/extensions/upload', $path, 'free-tools.zip')->get_status());
        self::assertSame(self::SCRIPT, $this->file('greeter'));
        self::assertSame(422, $this->upload('/addons/extensions/zipped/upload', $path, 'free-tools.zip')->get_status(), 'it replaces only the extension it names');
        self::assertSame(200, $this->upload('/addons/extensions/greeter/upload', $path, 'free-tools.zip')->get_status());
        self::assertSame($other, $this->file('greeter'));
        self::assertFalse($this->settings('greeter')['token'][1]);
        unlink($path);
    }

    /**
     * PLAN 967: what the web server hands out follows what runs. A file published while the extension ran goes
     * when it is switched off, when its new files no longer have it, and with the plugin.
     */
    public function testPublishedFilesFollowWhatRuns(): void
    {
        $script = "extension \"shelf\" { name: \"Shelf\", needs: { assets: serve } }\non person_erased nothing\n";
        $this->request('POST', '/addons/extensions', ['id' => 'shelf', 'name' => 'Shelf', 'files' => ['main.ocs' => $script, 'assets/a.css' => '.a{}', 'assets/b.css' => '.b{}']], nonce: true);
        self::assertSame(200, $this->enableExtension('shelf', ['assets'])->get_status());
        // A fresh container each time, as each request has: one kept would remember the extension as it was.
        $assets = static function (): \OrillaCartExtensions\Packages\Application\ExtensionAssets {
            $assets = OnTheSite::get(\OrillaCartExtensions\Packages\Application\ExtensionAssets::class);

            return $assets;
        };
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/shelf';
        $published = static fn(): array => array_map('basename', \is_array($found = glob($folder . '/*.css')) ? $found : []);
        self::assertNotNull($assets()->url('shelf', 'a.css'));
        self::assertNotNull($assets()->url('shelf', 'b.css'));
        self::assertCount(2, $published());

        $this->request('POST', '/addons/extensions/shelf/disable', nonce: true);
        self::assertSame([], $published(), 'switched off, nothing of it is served');

        // A version without b.css: only what it prints is published again.
        self::assertSame(200, $this->request('DELETE', '/addons/extensions/shelf/files/assets/b.css', nonce: true)->get_status());
        $this->enableExtension('shelf', ['assets']);
        self::assertNotNull($assets()->url('shelf', 'a.css'));
        self::assertCount(1, $published(), 'the old b.css went with the files that had it');
        self::assertStringStartsWith('a-', $published()[0]);

        $this->lifecycle()->end();
        self::assertDirectoryDoesNotExist(\dirname($folder), 'the plugin switched off serves no extension file');
        $this->takeDown();
    }

    public function testAPageOnlyReadsTheFiles(): void
    {
        $this->servingExtension('reader');
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/reader';
        $written = glob($folder . '/*.css');
        self::assertIsArray($written);
        self::assertCount(1, $written, 'written when it was enabled');

        // Gone from the disk: a page prints nothing, and writes nothing (PLAN 978).
        unlink($written[0]);
        $this->expectOutputRegex('/The extension "reader" serves a\.css, but the file is not on the web/');
        self::assertNull($this->assets()->url('reader', 'a.css'));
        self::assertSame([], glob($folder . '/*.css'));
        $this->takeDown();
    }

    public function testPublishingByARequestThatReadAnOlderStateChangesNothing(): void
    {
        // A request that read the extension enabled, before another switched it off.
        $old = $this->servingExtension('stale');
        $old->url('stale', 'a.css');
        $this->request('POST', '/addons/extensions/stale/disable', nonce: true);
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/stale';
        self::assertDirectoryDoesNotExist($folder);

        // It publishes what it read: the database says otherwise, so the folder stays as the other left it (PLAN 978).
        self::assertSame([], $old->publish('stale'));
        self::assertDirectoryDoesNotExist($folder);
        $this->takeDown();
    }

    public function testTheRequestThatUpdatesThePluginServesTheFiles(): void
    {
        $this->servingExtension('updated');
        $assets = $this->assets();
        $this->lifecycle($assets)->end();

        // Updated: the files are made right in the same request, before it renders (PLAN 992).
        $mark = get_option(\OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionRunningExtensions::MARK);
        $this->lifecycle($assets)->begin();
        self::assertNotSame($mark, get_option(\OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionRunningExtensions::MARK), 'the list of the running ones is made again');
        $url = $assets->url('updated', 'a.css');
        self::assertIsString($url);
        self::assertFileExists(wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/updated/' . basename($url));

        do_action('deactivated_plugin', 'akismet/akismet.php', false);
        self::assertNotNull($assets->url('updated', 'a.css'), 'another plugin switched off is nothing to it');
        do_action('deactivated_plugin', 'orillacart/orillacart.php', false);
        self::assertDirectoryDoesNotExist(wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions', 'the shop switched off takes its extensions\' files along');
        $this->lifecycle($assets)->begin();
        self::assertNotNull($assets->url('updated', 'a.css'), 'switched on again, written again');
        $this->takeDown();
    }

    public function testFilesThatCouldNotBeRemovedAreShownAndMadeRightLater(): void
    {
        $this->servingExtension('stuck');
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/stuck';
        $health = $this->health();

        $this->expectOutputRegex('#The extension files \S+/extensions/stuck/a-[0-9a-f]{12}\.css could not be made right#');
        chmod($folder, 0o555);
        try {
            $this->request('POST', '/addons/extensions/stuck/disable', nonce: true);
            $left = glob($folder . '/*.css');
            self::assertIsArray($left);
            self::assertCount(1, $left, 'still on disk, still served');
            // Site Health tries again, and names what stays (PLAN 979).
            self::assertSame('critical', $health->check()['status']);
            self::assertStringContainsString($left[0], $health->check()['description']);
        } finally {
            chmod($folder, 0o755);
        }
        self::assertNotSame('critical', $health->check()['status']);
        self::assertDirectoryDoesNotExist($folder);
        $this->takeDown();
    }

    public function testMakingRightKeepsWhatTheExtensionServesNow(): void
    {
        $this->servingExtension('back');
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/back';

        $this->expectOutputRegex('#could not be made right#');
        chmod($folder, 0o555);
        try {
            $this->request('POST', '/addons/extensions/back/disable', nonce: true);
        } finally {
            chmod($folder, 0o755);
        }
        // Switched on again, with the same files: the file that stayed is the one it serves, and stays (PLAN 984, 993).
        self::assertSame(200, $this->enableExtension('back', ['assets'])->get_status());
        $url = $this->assets()->url('back', 'a.css');
        self::assertIsString($url);
        $this->health()->check();
        self::assertFileExists($folder . '/' . basename($url));
        self::assertSame([$folder . '/' . basename($url)], glob($folder . '/*'));
        $this->takeDown();
    }

    /** @return iterable<string, array{int}> */
    public static function foldersNotToBeLookedInto(): iterable
    {
        yield 'not to be read (PLAN 985)' => [0o000];
        yield 'to be listed, not looked into (PLAN 989)' => [0o644];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('foldersNotToBeLookedInto')]
    public function testAFolderNotToBeLookedIntoIsNotTakenForEmpty(int $mode): void
    {
        $this->servingExtension('dark', 'assets/css/a.css');
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/dark';

        $this->expectOutputRegex('#The extension files \S+/extensions/dark/css could not be made right#');
        chmod($folder . '/css', $mode);
        try {
            $this->request('POST', '/addons/extensions/dark/disable', nonce: true);
            self::assertStringContainsString($folder . '/css', $this->health()->check()['description']);
        } finally {
            chmod($folder . '/css', 0o755);
        }
        $this->health()->check();
        self::assertDirectoryDoesNotExist($folder);
        $this->takeDown();
    }

    public function testWithoutTheLockNothingChanges(): void
    {
        $this->servingExtension('nolock');
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/nolock';
        $lock = wp_upload_dir(null, false)['basedir'] . '/orillacart/.extension-files.lock';

        $this->expectOutputRegex('#The extension files \S+/extensions/nolock could not be made right#');
        chmod($lock, 0o000);
        try {
            $this->request('POST', '/addons/extensions/nolock/disable', nonce: true);
            $left = glob($folder . '/*.css');
            self::assertIsArray($left);
            self::assertCount(1, $left, 'nothing removed without the lock (PLAN 987, 991)');
            self::assertStringContainsString($folder, $this->health()->check()['description']);
        } finally {
            chmod($lock, 0o644);
        }
        $this->health()->check();
        self::assertDirectoryDoesNotExist($folder, 'made right once the lock is had');
        $this->takeDown();
    }

    public function testAFolderOfNoExtensionGoes(): void
    {
        $this->servingExtension('kept');
        $root = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions';
        mkdir($root . '/gone');
        file_put_contents($root . '/gone/x-0123456789ab.css', '.x{}');

        $this->health()->check();
        self::assertDirectoryDoesNotExist($root . '/gone');
        self::assertDirectoryExists($root . '/kept');
        self::assertFileExists($root . '/.htaccess');
        $this->takeDown();
    }

    public function testAStartThatFailsLeavesTheSiteUpAndIsTriedAgainLater(): void
    {
        $plugin = new \OrillaCartExtensions\Platform\OwnPlugin();
        $running = self::createStub(\OrillaCartExtensions\Packages\Application\RunningExtensions::class);
        $tries = 0;
        $running->method('changed')->willReturnCallback(static function () use (&$tries): void {
            ++$tries;
            throw new \RuntimeException('no table');
        });
        $logger = new \OrillaCart\Tests\Fixtures\Http\MemoryLogger();
        $lifecycle = new \OrillaCartExtensions\Platform\WordPress\OwnLifecycle($this->assets(), new \OrillaCartExtensions\Packages\Infrastructure\WordPress\UploadedAssetFiles(), $running, new \OrillaCartExtensions\Platform\Scripting\PreparedFolder($plugin), $plugin, $logger);
        delete_option(\OrillaCartExtensions\Platform\WordPress\OwnLifecycle::BUILD_OPTION);
        try {
            $lifecycle->begin();
            $lifecycle->begin();
            self::assertSame(1, $tries, 'not on every request');
            self::assertCount(1, $logger->records);
            self::assertFalse(get_option(\OrillaCartExtensions\Platform\WordPress\OwnLifecycle::BUILD_OPTION));
        } finally {
            delete_transient('orillacart_extensions_not_ready');
            $this->takeDown();
        }
    }

    public function testNothingWritesOnceThePluginIsSwitchedOff(): void
    {
        $this->servingExtension('late');
        // A Site Health check that began before the plugin was switched off, and runs on after.
        $health = $this->health();
        $this->lifecycle()->end();
        $health->check();
        self::assertDirectoryDoesNotExist(wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions', 'nothing written back (PLAN 995)');

        $this->lifecycle()->begin();
        self::assertNotNull($this->assets()->url('late', 'a.css'), 'switched on again, written again');
        $this->takeDown();
    }

    public function testAnEnableThatCannotWriteEveryFileShowsNoneAndSaysSo(): void
    {
        $script = "extension \"part\" { name: \"Part\", needs: { assets: serve } }\non person_erased nothing\n";
        $this->request('POST', '/addons/extensions', ['id' => 'part', 'name' => 'Part', 'files' => ['main.ocs' => $script, 'assets/a.css' => '.a{}', 'assets/sub/b.css' => '.b{}']], nonce: true);
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/part';
        wp_mkdir_p($folder . '/sub');

        $this->expectOutputRegex('#The extension files \S+/extensions/part/sub/b-[0-9a-f]{12}\.css could not be made right#');
        chmod($folder . '/sub', 0o555);
        try {
            $enabled = $this->enableExtension('part', ['assets']);
            // The one that could be written is not shown alone; the answer says what is missing (PLAN 996).
            self::assertSame([], glob($folder . '/a-*.css'));
            $notRight = $this->data($enabled)['files_not_right'] ?? null;
            self::assertIsArray($notRight);
            self::assertCount(1, $notRight);
            self::assertIsString($notRight[0]);
            self::assertStringStartsWith($folder . '/sub/b-', $notRight[0]);
        } finally {
            // Left empty, it went: the folder it is in may be written.
            if (is_dir($folder . '/sub')) {
                chmod($folder . '/sub', 0o755);
            }
        }
        $this->takeDown();
    }

    public function testADisableThatCannotRemoveTheFilesSaysSo(): void
    {
        $this->servingExtension('loud');
        $folder = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/loud';

        $this->expectOutputRegex('#could not be made right#');
        chmod($folder, 0o555);
        try {
            $notRight = $this->data($this->request('POST', '/addons/extensions/loud/disable', nonce: true))['files_not_right'] ?? null;
            self::assertIsArray($notRight);
            self::assertCount(1, $notRight, 'the old file still served, and said (PLAN 996)');
        } finally {
            chmod($folder, 0o755);
        }
        $this->takeDown();
    }

    public function testWithoutTheFoldersRulesNothingIsPublished(): void
    {
        $root = wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions';
        wp_mkdir_p($root);
        file_put_contents($root . '/.htaccess', "# not the shop's\n");
        $this->expectOutputRegex('#The extension files \S+/extensions/\.htaccess could not be made right#');
        chmod($root . '/.htaccess', 0o444);
        try {
            $this->servingExtension('bare');
            // Apache would serve them without nosniff, the SVG policy, revalidation: none goes up (PLAN 997).
            self::assertDirectoryDoesNotExist($root . '/bare');
        } finally {
            chmod($root . '/.htaccess', 0o644);
        }
        $this->assets()->publishAll();
        self::assertNotNull($this->assets()->url('bare', 'a.css'), 'with its rules, published');
        $this->takeDown();
    }

    public function testOnlyAnOnInTheLockAllowsWriting(): void
    {
        $this->servingExtension('word');
        $this->takeDown();
        // Emptied, and "off" not written after: a full disk (PLAN 999).
        file_put_contents(wp_upload_dir(null, false)['basedir'] . '/orillacart/.extension-files.lock', '');
        $this->assets()->publishAll();
        self::assertDirectoryDoesNotExist(wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions/word');
        $this->takeDown();
    }

    public function testTheProbeWritesNothingOnceThePluginIsSwitchedOff(): void
    {
        $this->lifecycle()->end();
        delete_transient('orillacart_extension_files_check');
        $this->health()->check();
        self::assertDirectoryDoesNotExist(wp_upload_dir(null, false)['basedir'] . '/orillacart/extensions', 'no probe, no folder (PLAN 1000)');
        $this->takeDown();
    }

    public function testALinkOnTheWayIsNotFollowed(): void
    {
        $script = "extension \"linked\" { name: \"Linked\", needs: { assets: serve } }\non person_erased nothing\n";
        $this->request('POST', '/addons/extensions', ['id' => 'linked', 'name' => 'Linked', 'files' => ['main.ocs' => $script, 'assets/css/a.css' => '.a{}']], nonce: true);
        $uploads = wp_upload_dir(null, false)['basedir'];
        $outside = $uploads . '/orillacart-outside';
        wp_mkdir_p($outside);
        wp_mkdir_p($uploads . '/orillacart/extensions/linked');
        symlink($outside, $uploads . '/orillacart/extensions/linked/css');

        $this->expectOutputRegex('#could not be made right#');
        try {
            $notRight = $this->data($this->enableExtension('linked', ['assets']))['files_not_right'] ?? null;
            self::assertSame([], glob($outside . '/*'), 'nothing written through it (PLAN 1001)');
            self::assertIsArray($notRight);
            self::assertNotSame([], $notRight);
        } finally {
            @unlink($uploads . '/orillacart/extensions/linked/css');
            $written = glob($outside . '/*');
            array_map('unlink', \is_array($written) ? $written : []);
            rmdir($outside);
        }
        $this->takeDown();
    }

    /** Takes every extension's files down and switches writing them on again, as the suite found it. */
    private function takeDown(): void
    {
        $files = new \OrillaCartExtensions\Packages\Infrastructure\WordPress\UploadedAssetFiles();
        $files->clear();
        $files->switchOn();
        update_option(\OrillaCartExtensions\Platform\WordPress\OwnLifecycle::BUILD_OPTION, new \OrillaCartExtensions\Platform\OwnPlugin()->build(), true);
    }

    private function lifecycle(?\OrillaCartExtensions\Packages\Application\ExtensionAssets $assets = null): \OrillaCartExtensions\Platform\WordPress\OwnLifecycle
    {
        $plugin = new \OrillaCartExtensions\Platform\OwnPlugin();

        return new \OrillaCartExtensions\Platform\WordPress\OwnLifecycle($assets ?? $this->assets(), new \OrillaCartExtensions\Packages\Infrastructure\WordPress\UploadedAssetFiles(), new \OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionRunningExtensions(new \OrillaCartExtensions\Packages\Infrastructure\SiteKeys()), new \OrillaCartExtensions\Platform\Scripting\PreparedFolder($plugin), $plugin, new \Psr\Log\NullLogger());
    }

    private function health(): \OrillaCartExtensions\Packages\Infrastructure\WordPress\Admin\ExtensionFilesHealth
    {
        return new \OrillaCartExtensions\Packages\Infrastructure\WordPress\Admin\ExtensionFilesHealth(new \OrillaCartExtensions\Packages\Infrastructure\WordPress\UploadedAssetFiles(), $this->assets());
    }

    /** An extension with one asset, enabled with `assets` granted; the assets as a page reads them. */
    /** @param array<string, string> $more other files */
    private function servingExtension(string $id, string $asset = 'assets/a.css', array $more = []): \OrillaCartExtensions\Packages\Application\ExtensionAssets
    {
        $script = 'extension "' . $id . '" { name: "' . ucfirst($id) . "\", needs: { assets: serve } }\non person_erased nothing\n";
        $this->request('POST', '/addons/extensions', ['id' => $id, 'name' => ucfirst($id), 'files' => ['main.ocs' => $script, $asset => '.a{}', ...$more]], nonce: true);
        self::assertSame(200, $this->enableExtension($id, ['assets'])->get_status());

        return $this->assets();
    }

    /** As a fresh request has them: a container kept would remember the extensions as they were. */
    private function assets(): \OrillaCartExtensions\Packages\Application\ExtensionAssets
    {
        $assets = OnTheSite::get(\OrillaCartExtensions\Packages\Application\ExtensionAssets::class);

        return $assets;
    }

    private function file(string $id): ?string
    {
        foreach ($this->rows($this->data($this->request('GET', '/addons/extensions/' . $id))['files']) as $file) {
            if ($file['path'] === 'main.ocs') {
                return self::string($file['content']);
            }
        }

        return null;
    }

    /**
     * @return array<string, array{string, bool}> each setting's value as shown, and whether a secret is set
     *
     * @phpstan-impure
     */
    private function settings(string $id): array
    {
        $out = [];
        foreach ($this->rows($this->data($this->request('GET', '/addons/extensions/' . $id))['settings']) as $setting) {
            if (\in_array($setting['key'], ['greeting', 'token'], true)) {
                $out[self::string($setting['key'])] = [\is_string($setting['value'] ?? null) ? $setting['value'] : '', ($setting['set'] ?? false) === true];
            }
        }

        return $out;
    }

    public function testFilesAreCheckedWithoutBeingSaved(): void
    {
        $answer = $this->data($this->request('POST', '/addons/extensions/script-check', ['files' => ['a.ocs' => "fn ok() { return 1 }\n", 'b.ocs' => "fn bad() {\n  return nothing()\n}\n", 'templates/x.html' => '{{ x }}'], 'id' => 'draft'], nonce: true));

        self::assertSame([['file' => 'b.ocs', 'line' => 2, 'column' => 10, 'message' => 'Unknown name "nothing"']], $answer['findings']);
        self::assertSame(['findings' => []], $this->data($this->request('POST', '/addons/extensions/script-check', ['files' => ['main.ocs' => "fn ok() { return 1 }\n"]], nonce: true)));
        self::assertSame(200, $this->request('POST', '/addons/extensions/script-check', ['files' => []], nonce: true)->get_status(), 'nothing to check is fine');
        // Design 83: a form is a page's no, and a screen's yes, in the template it names and in what that includes.
        $files = [
            'main.ocs' => "admin_page \"/desk\" { title: \"Desk\", template: \"desk.html\" } fn(request) {\n  return {}\n}\n",
            'templates/desk.html' => '<form>{{> fields.html }}</form>',
            'templates/fields.html' => '<input name="email">',
            'templates/page.html' => '<form></form>',
        ];
        $findings = $this->data($this->request('POST', '/addons/extensions/script-check', ['files' => $files], nonce: true))['findings'];
        self::assertIsArray($findings);
        self::assertSame(['templates/page.html'], array_column($findings, 'file'), (string) wp_json_encode($findings));
        $reference = $this->data($this->request('GET', '/addons/extensions/script-reference'));
        self::assertContains('let', self::assoc($reference['keywords']));
        self::assertArrayHasKey('product_after_details', self::assoc($reference['slots']));
        self::assertArrayHasKey('order_refunded', self::assoc($reference['events']));
        self::assertArrayHasKey('{{#items}}…{{/items}}', self::assoc($reference['templates']), 'the tags of an extension\'s templates');
        self::assertArrayNotHasKey('template_sandbox', $reference);
        self::assertStringStartsWith('# Writing extension scripts', self::string($this->data($this->request('GET', '/addons/extensions/script-guide'))['markdown']));
    }

    /** PLAN 1427: the visitor is asked until the owner chooses otherwise. */
    public function testTheOwnerChoosesWhatExtensionsKeepInShoppersBrowsers(): void
    {
        $path = '/addons/extensions/shopper-values';
        delete_option(OptionShopperValues::OPTION);
        try {
            self::assertSame(['keep' => 'agreed'], $this->data($this->request('GET', $path)));
            self::assertSame(['keep' => 'never'], $this->data($this->request('PUT', $path, ['keep' => 'never'], nonce: true)));
            self::assertSame(['keep' => 'never'], $this->data($this->request('GET', $path)));
            self::assertSame(422, $this->request('PUT', $path, ['keep' => 'sometimes'], nonce: true)->get_status());
            $this->actAs('subscriber');
            self::assertSame(403, $this->request('PUT', $path, ['keep' => 'always'], nonce: true)->get_status());
        } finally {
            delete_option(OptionShopperValues::OPTION);
        }
    }

    public function testTheOwnerChoosesWhetherTheShopWritesWhenAnExtensionFails(): void
    {
        $path = '/addons/extensions/failure-mail';
        delete_option(OptionFailureMail::OPTION);
        try {
            self::assertSame(['send' => true], $this->data($this->request('GET', $path)));
            self::assertSame(['send' => false], $this->data($this->request('PUT', $path, ['send' => false], nonce: true)));
            self::assertSame(['send' => false], $this->data($this->request('GET', $path)));
            self::assertSame(422, $this->request('PUT', $path, [], nonce: true)->get_status(), 'left out is not no');
            $this->actAs('subscriber');
            self::assertSame(403, $this->request('PUT', $path, ['send' => true], nonce: true)->get_status());
        } finally {
            delete_option(OptionFailureMail::OPTION);
        }
    }

    public function testAnExtensionMustDeclareWhatItNeedsAndTheManagerMustGrantIt(): void
    {
        $this->request('POST', '/addons/extensions', ['id' => 'reader', 'name' => 'Reader', 'files' => ['main.ocs' => "extension \"reader\" { needs: { orders: read } }\non person_erased nothing\nfn count() { return 1 }\n"]], nonce: true);

        $refused = $this->enableExtension('reader', []);
        self::assertSame(422, $refused->get_status());
        self::assertStringContainsString('orders:read', self::string($this->data($refused)['message']));

        $enabled = $this->data($this->enableExtension('reader', ['orders:read']));
        self::assertSame(['orders:read'], $enabled['granted']);

        $reference = $this->data($this->request('GET', '/addons/extensions/script-reference'));
        self::assertContains('upper', (array) $reference['filters']);
        self::assertContains('money', array_column($this->rows($reference['functions']), 'name'));
    }

    public function testTheIdAndTheFileNamesAreChecked(): void
    {
        self::assertSame(422, $this->request('POST', '/addons/extensions', ['id' => 'Bad Id', 'name' => 'X'], nonce: true)->get_status());
        $this->request('POST', '/addons/extensions', ['id' => 'ok', 'name' => 'Ok'], nonce: true);
        self::assertSame(422, $this->request('PUT', '/addons/extensions/ok/files/' . rawurlencode('../evil.php'), ['content' => ''], nonce: true)->get_status());
        self::assertSame(422, $this->request('PUT', '/addons/extensions/ok/files/' . rawurlencode('script.php'), ['content' => ''], nonce: true)->get_status());
        self::assertSame(422, $this->request('POST', '/addons/extensions', ['id' => 'ok', 'name' => 'Twice'], nonce: true)->get_status(), 'an id taken');
    }

    private static function string(mixed $value): string
    {
        return \is_string($value) ? $value : '';
    }

    /** @return list<array<string, mixed>> */
    private function rows(mixed $value): array
    {
        $rows = [];
        foreach (\is_array($value) ? $value : [] as $row) {
            $rows[] = self::assoc($row);
        }

        return $rows;
    }

    public function testAnExtensionThatPrintsHtmlIsEnabledOnlyByWhoMayPublishIt(): void
    {
        $files = ['main.ocs' => "extension \"boxed\" { name: \"Boxed\" }\non person_erased nothing\nfn one() { return 1 }\n", 'templates/box.html' => '<p>{{ "Boxed" }}</p>'];
        $this->request('POST', '/addons/extensions', ['id' => 'boxed', 'name' => 'Boxed', 'files' => $files], nonce: true);

        $this->actAs('orillacart_shop_manager');
        $refused = $this->enableExtension('boxed', []);
        self::assertSame(422, $refused->get_status());
        self::assertSame('orillacart_extension_needs_unfiltered_html', $this->data($refused)['code'], 'a manager may not publish raw HTML, so may not enable what prints it');
        $this->request('POST', '/addons/extensions', ['id' => 'plain', 'name' => 'Plain', 'files' => ['main.ocs' => "extension \"plain\" { name: \"Plain\" }\non person_erased nothing\nfn one() { return 1 }\n"]], nonce: true);
        self::assertSame(200, $this->enableExtension('plain', [])->get_status(), 'one with scripts only, a manager enables');

        $this->actAs('administrator');
        self::assertSame(200, $this->enableExtension('boxed', [])->get_status());
    }

    public function testAnExtensionsTestsSendNoMailAndSayWhatTheyWouldHaveSent(): void
    {
        $sent = 0;
        $count = static function (mixed $short) use (&$sent): mixed {
            ++$sent;

            return $short;
        };
        add_filter('pre_wp_mail', $count);
        $source = "extension \"mailer\" { name: \"Mailer\", needs: { email: send } }\non person_erased nothing\n\ntest \"mails\" fn() {\n  assert shop.email.send(\"someone@gmail.com\", \"Hi\", \"<p>Hi</p>\")\n}\n";
        try {
            $this->request('POST', '/addons/extensions', ['id' => 'mailer', 'name' => 'Mailer', 'files' => ['main.ocs' => $source]], nonce: true);
            $tests = $this->rows($this->data($this->request('POST', '/addons/extensions/mailer/test', [], nonce: true))['tests']);
        } finally {
            remove_filter('pre_wp_mail', $count);
        }

        self::assertSame(0, $sent, 'a test reaches no one, whatever it declares');
        self::assertTrue($tests[0]['ok'], (string) json_encode($tests[0]));
        self::assertSame([['function' => 'shop.email.send', 'arguments' => ['someone@gmail.com', 'Hi', '<p>Hi</p>']]], $tests[0]['effects']);
    }

    public function testAnExtensionsOwnEmailIsTriedInItsTestsListedLaidOutAndSent(): void
    {
        $sent = [];
        $catch = static function (mixed $short, array $mail) use (&$sent): bool {
            $sent[] = self::string($mail['subject'] ?? null) . ' ' . trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags(self::string($mail['message'] ?? null))));

            return true;
        };
        $source = <<<'OCS'
            extension "wishes" { name: "Wishes", needs: { email: send } }
            on person_erased nothing

            email "birthday" {
              title: "Birthday wishes"
              values: { first_name: "First name", code: "Coupon code" }
              places: { gift: "The gift" }
              samples: { first_name: "Ada" }
              subject: "Happy birthday, {first_name}"
              pieces: [{ type: "text", text: "Your code is {code}" }, { type: "button", text: "Open it", to: "gift" }]
            }

            test "wishes" fn() { assert shop.email.send_own("birthday", "ada@shop.example", { first_name: "Ada" }) }
            test "of another site" fn() { shop.email.send_own("birthday", "ada@shop.example", { gift: "https://elsewhere.example/" }) }
            test "of no value" fn() { shop.email.send_own("birthday", "ada@shop.example", { last_name: "Lovelace" }) }
            test "of no email" fn() { shop.email.send_own("other", "ada@shop.example") }
            OCS;
        add_filter('pre_wp_mail', $catch, 10, 2);
        try {
            $this->request('POST', '/addons/extensions', ['id' => 'wishes', 'name' => 'Wishes', 'files' => ['main.ocs' => $source]], nonce: true);
            $tests = $this->rows($this->data($this->request('POST', '/addons/extensions/wishes/test', [], nonce: true))['tests']);
            self::assertSame([true, false, false, false], array_column($tests, 'ok'), (string) json_encode($tests));
            self::assertSame([], $sent, 'a test reaches no one');

            $enabled = $this->enableExtension('wishes', ['email:send']);
            self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
            // As the next request finds the shop: this one asked its add-ons what they bring before the extension was on.
            $shop = self::kernel()->container();
            $editor = $shop->get(EmailEditor::class);
            $emails = $shop->get(ExtensionEmails::class);
            self::assertInstanceOf(EmailEditor::class, $editor);
            self::assertInstanceOf(ExtensionEmails::class, $emails);
            $listed = array_find($editor->all(), static fn(EmailItemView $email): bool => $email->name === 'add-on-wishes_birthday');
            self::assertSame(['Birthday wishes', 'Wishes (wishes)'], [$listed?->title, $listed?->extension]);
            self::assertNotSame('rest_no_route', $this->request('GET', '/emails/add-on-wishes_birthday')->as_error()?->get_error_code(), 'the editor asks for it by that name');
            $editor->save('add-on-wishes_birthday', new SaveEmail('For {first_name}', [['type' => 'text', 'text' => 'Take {code}']]), get_current_user_id());

            self::assertTrue($emails->sendOwn('wishes_birthday', 'ada@shop.example', ['first_name' => 'Ada', 'code' => 'HB-1']));
            self::assertCount(1, $sent);
            self::assertStringStartsWith('For Ada ', implode(' ', $sent));
            self::assertStringContainsString(' Take HB-1 ', implode(' ', $sent));
        } finally {
            remove_filter('pre_wp_mail', $catch);
        }
        $editor->reset('add-on-wishes_birthday');
    }

    /** @return array<string, mixed> */
    private static function assoc(mixed $value): array
    {
        $assoc = [];
        foreach (\is_array($value) ? $value : [] as $key => $item) {
            $assoc[(string) $key] = $item;
        }

        return $assoc;
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function said(string $name, array $arguments): string
    {
        $tools = self::kernel()->container()->get(\OrillaCart\Assistant\Application\AssistantTools::class);
        self::assertInstanceOf(\OrillaCart\Assistant\Application\AssistantTools::class, $tools);
        $caller = new \OrillaCart\Assistant\Application\Dto\Caller(get_current_user_id(), null, false);
        $tool = $tools->find($name, $caller);
        self::assertNotNull($tool, $name);

        return (string) $tools->describe($tool, $arguments, $caller);
    }
}
