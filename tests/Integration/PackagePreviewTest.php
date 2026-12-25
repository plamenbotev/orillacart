<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

/**
 * The assistant calls the preview of an extension's views without asking the owner, and what it answers leaves the shop.
 * So a preview runs on made-up data alone, as a test does (design 93): nothing of the shop's nor of the extension's own
 * records and settings, whatever a manager granted, and nothing it writes stays.
 */
final class PackagePreviewTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "previewed" { name: "Previewed", version: "1.2", needs: { http: ["api.carrier.example"], products: read, customers: read } }
        settings { key: secret { label: "Key" }, greeting: text { label: "Greeting" } }
        object "note" { fields: { text: text } }
        page "/writes" { template: "count.html" } fn(request) {
          objects.note.create({ text: "from a page" })
          return { n: objects.note.count({}) }
        }
        page "/reads" { template: "count.html" } fn(request) { return { n: objects.note.count({}) } }
        route GET "/count" { who: manager } fn(request) { return respond.html("count.html", { n: objects.note.count({}) }) }
        route GET "/everything" { who: manager } fn(request) {
          return { key: settings.get("key"), greeting: settings.get("greeting"), customer: shop.customers.find(1), products: shop.catalog.list({}).products|map(fn(p) { return p.name })|slice(0, 2) }
        }
        route POST "/refund" { who: manager, risk: money } fn(request) { return { refunded: true } }
        fn note() { objects.note.create({ text: "a real one" }) }
        site_block "tracking" { title: "Tracking", settings: { count: number { label: "Count" } }, fn render(settings, context) {
          return "<p>" ~ http.get("https://api.carrier.example/parcels").json.parcels|slice(0, settings.count ?? 9)|join(",") ~ "</p>"
        } }
        OCS;
    private const string EXAMPLE = '{ "title": "Two parcels", "settings": { "greeting": "Hello" }, "shows": [{ "kind": "site_block", "name": "tracking", "settings": { "count": 1 } }],
        "http": [{ "request": { "method": "GET", "url": "https://api.carrier.example/parcels" }, "response": { "json": { "parcels": [1, 2] } } },
            { "request": { "method": "GET", "url": "https://api.carrier.example/other" }, "response": {} }] }';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/previewed', nonce: true);
        $made = $this->request('POST', '/addons/extensions', ['id' => 'previewed', 'name' => 'Previewed', 'files' => [
            'main.ocs' => self::SCRIPT,
            'templates/count.html' => '<p>{{ n }} notes</p>',
            'examples/two.json' => self::EXAMPLE,
        ]], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
    }

    protected function tearDown(): void
    {
        $this->request('DELETE', '/addons/extensions/previewed', nonce: true);
        parent::tearDown();
    }

    public function testAViewIsDrawnFromTheSavedFilesInTheSituationOfAnExample(): void
    {
        $view = $this->data($this->preview(['kind' => 'site_block', 'name' => 'tracking', 'example' => 'two']));
        self::assertSame('<p>1</p>', $view['html'], 'with the settings the example gives the view');
        self::assertSame([['method' => 'GET', 'url' => 'https://api.carrier.example/parcels', 'status' => 200]], $view['http']);
        self::assertSame(['GET https://api.carrier.example/other'], $view['unused']);
        self::assertSame(['1.2', false], [$view['version'], $view['live']], 'a draft');
        self::assertSame('<p>1,2</p>', $this->html(['kind' => 'site_block', 'name' => 'tracking', 'example' => 'two', 'settings' => ['count' => 2]]));

        $this->enable();
        self::assertTrue($this->data($this->preview(['kind' => 'page', 'name' => '/reads']))['live']);
        $written = $this->request('PUT', '/addons/extensions/previewed/files/templates/count.html', ['content' => '<p>{{ n }} of them</p>'], nonce: true);
        self::assertSame(200, $written->get_status(), (string) wp_json_encode($written->get_data()));
        $view = $this->data($this->preview(['kind' => 'page', 'name' => '/reads']));
        self::assertSame(['<p>0 of them</p>', false], [$view['html'], $view['live']], 'the new files, which customers do not have yet');
    }

    public function testAPreviewReadsNothingOfTheShopNorOfTheExtensionsOwn(): void
    {
        $this->enable();
        $saved = $this->request('PUT', '/addons/extensions/previewed/settings', ['settings' => ['key' => 'a-stored-secret', 'greeting' => 'Stored']], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        $ran = $this->request('POST', '/addons/extensions/previewed/run', ['function' => 'note', 'arguments' => []], nonce: true);
        self::assertSame(200, $ran->get_status(), (string) wp_json_encode($ran->get_data()));

        $view = $this->data($this->preview(['kind' => 'route', 'name' => 'GET /everything', 'example' => 'two']));
        self::assertSame(['key' => null, 'greeting' => 'Hello', 'customer' => null, 'products' => ['Desk lamp', 'Wool blanket']], $view['data']);
        self::assertSame('<p>0 notes</p>', $this->html(['kind' => 'page', 'name' => '/reads']), 'nor its stored records');
    }

    public function testWhatAPreviewWritesIsUndoneAndSaid(): void
    {
        $view = $this->data($this->preview(['kind' => 'page', 'name' => '/writes']));

        self::assertSame('<p>1 notes</p>', $view['html']);
        self::assertSame('<p>0 notes</p>', $this->html(['kind' => 'page', 'name' => '/reads']));
    }

    public function testAViewThatFailsSaysWhyAndCountsTowardsNothing(): void
    {
        $this->enable();
        $answer = $this->preview(['kind' => 'site_block', 'name' => 'tracking']);
        self::assertSame(422, $answer->get_status());
        self::assertStringContainsString('no answer for GET https://api.carrier.example/parcels', (string) wp_json_encode($answer->get_data(), JSON_UNESCAPED_SLASHES));
        self::assertStringContainsString('(main.ocs, line ', (string) wp_json_encode($answer->get_data()));

        self::assertSame([], $this->data($this->request('GET', '/addons/extensions/previewed'))['failures']);
        self::assertSame([], $this->data($this->request('GET', '/addons/extensions/previewed/runs'))['runs']);
    }

    public function testWhatAViewDoesNotTakeIsRefused(): void
    {
        foreach ([
            [['kind' => 'route', 'name' => 'POST /refund'], 'a POST route changes something'],
            [['kind' => 'page', 'name' => '/reads', 'settings' => ['a' => 1]], 'A page is given query, not settings.'],
            [['kind' => 'page', 'name' => '/reads', 'example' => 'three'], 'There is no example \"three\": the extension has two.'],
        ] as [$body, $said]) {
            $answer = $this->preview($body);
            self::assertSame(422, $answer->get_status());
            self::assertStringContainsString($said, (string) wp_json_encode($answer->get_data(), JSON_UNESCAPED_SLASHES));
        }
    }

    public function testAPreviewTakesNoBody(): void
    {
        $answer = $this->preview(['kind' => 'route', 'name' => '/count', 'body' => ['order' => 1]]);

        $said = (string) wp_json_encode($answer->get_data());
        self::assertSame(422, $answer->get_status(), $said);
        self::assertStringContainsString('{"field":"body","message":"This field is not expected."}', $said);
    }

    public function testWhatCanBeLookedAtIsListed(): void
    {
        $this->enable();
        $views = $this->data($this->request('GET', '/addons/extensions/previewed/views'));

        self::assertSame(['1.2', true], [$views['version'], $views['live']]);
        self::assertIsArray($views['views']);
        self::assertContains(['kind' => 'site_block', 'name' => 'tracking', 'title' => 'Tracking'], $views['views']);
        self::assertNotContains('/refund', array_column($views['views'], 'name'), 'a route that changes something is no view');
        self::assertSame([['name' => 'two', 'title' => 'Two parcels', 'shows' => [['kind' => 'site_block', 'name' => 'tracking', 'given' => ['count' => 1]]]]], json_decode((string) wp_json_encode($views['examples']), true));
    }

    /** Files nobody enabled are on no address of the site: what the frame needs of them is in its document. */
    public function testTheFrameOfAPreviewHoldsTheFilesNobodyHasEnabled(): void
    {
        foreach ([
            'templates/card.html' => '<p class="card">Card</p>',
            'assets/card.css' => '.card { background: url("dot.svg") } /* </style><script>x</script> */',
            'assets/card.js' => 'console.log("drawn")',
            'assets/dot.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><circle r="1"/></svg>',
            'card.ocs' => 'page "/card" { template: "card.html", assets: ["card.css", "card.js"] } fn(request) { return {} }',
        ] as $path => $content) {
            $written = $this->request('PUT', '/addons/extensions/previewed/files/' . $path, ['content' => $content], nonce: true);
            self::assertSame(200, $written->get_status(), (string) wp_json_encode($written->get_data()));
        }
        $answer = $this->request('POST', '/addons/extensions/previewed/preview-page', ['kind' => 'page', 'name' => '/card'], nonce: true);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $document = $this->data($answer)['document'];
        self::assertIsString($document);

        self::assertStringContainsString('url("data:image/svg+xml;base64,', $document);
        self::assertStringNotContainsString('</style><script>x', $document);
        self::assertStringContainsString("default-src 'none'", html_entity_decode($document, \ENT_QUOTES));
        self::assertStringNotContainsString('/extensions/previewed/card', $document, 'no address of its files');
        self::assertSame(1, preg_match('~id="orillacart-frame">(.*?)</script>~s', $document, $found));
        $given = json_decode($found[1], true);
        self::assertIsArray($given);
        self::assertSame([['name' => 'previewed/card.js', 'code' => 'console.log("drawn")']], $given['scripts']);
        self::assertSame(['product' => null, 'category' => null], $given['page']);
    }

    private function enable(): void
    {
        $enabled = $this->request('POST', '/addons/extensions/previewed/enable', ['grant' => ['http', 'products:read', 'customers:read']], nonce: true);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    /** @param array<string, mixed> $body */
    private function preview(array $body): \WP_REST_Response
    {
        return $this->request('POST', '/addons/extensions/previewed/preview', $body, nonce: true);
    }

    /** @param array<string, mixed> $body */
    private function html(array $body): string
    {
        $answer = $this->preview($body);
        self::assertSame(200, $answer->get_status(), (string) wp_json_encode($answer->get_data()));
        $html = $this->data($answer)['html'] ?? null;
        self::assertIsString($html);

        return trim(strip_tags($html, '<p>'));
    }
}
