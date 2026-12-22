<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

/**
 * The assistant calls the preview of an extension's views without asking the owner. So a preview only reads: a
 * handler that would change the shop is refused, the other extensions' slots it shows included, and a route that
 * is not GET is not previewed at all (it is called as its own tool, which asks when the owner said so). Before,
 * the preview ran `POST /refund` with the body the caller chose and every host function that writes.
 */
final class PackagePreviewTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "previewed" { name: "Previewed" }
        object "note" { fields: { text: text } }
        page "/writes" { template: "count.html" } fn(request) {
          objects.note.create({ text: "from a page" })
          return { n: objects.note.count({}) }
        }
        page "/reads" { template: "count.html" } fn(request) { return { n: objects.note.count({}) } }
        slot "cart_after" { template: "count.html" } fn(context) {
          objects.note.create({ text: "from a slot" })
          return { n: 1 }
        }
        route GET "/count" { who: manager } fn(request) { return respond.html("count.html", { n: objects.note.count({}) }) }
        route POST "/refund" { who: manager, risk: money } fn(request) {
          objects.note.create({ text: "refunded" })
          return { refunded: true }
        }
        OCS;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->request('DELETE', '/addons/extensions/previewed', nonce: true);
        $made = $this->request('POST', '/addons/extensions', ['id' => 'previewed', 'name' => 'Previewed', 'files' => [
            'main.ocs' => self::SCRIPT,
            'templates/count.html' => '<p>{{ n }} notes</p>',
        ]], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $enabled = $this->request('POST', '/addons/extensions/previewed/enable', ['grant' => []], nonce: true);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    protected function tearDown(): void
    {
        $this->request('DELETE', '/addons/extensions/previewed', nonce: true);
        parent::tearDown();
    }

    public function testAPreviewOfAPageThatWritesIsRefusedAndChangesNothing(): void
    {
        $answer = $this->preview(['kind' => 'page', 'name' => '/writes']);

        self::assertGreaterThanOrEqual(400, $answer->get_status());
        self::assertStringContainsString('may only read', (string) wp_json_encode($answer->get_data()));
        self::assertSame('<p>0 notes</p>', $this->html(['kind' => 'page', 'name' => '/reads']));
    }

    public function testASlotsPreviewRunsItsHandlersOnlyReading(): void
    {
        $this->preview(['kind' => 'slot', 'name' => 'cart_after']);

        self::assertSame('<p>0 notes</p>', $this->html(['kind' => 'page', 'name' => '/reads']));
    }

    public function testARouteThatIsNotGetIsNotPreviewed(): void
    {
        $answer = $this->preview(['kind' => 'route', 'name' => 'POST /refund']);

        self::assertSame('orillacart_extension_preview_reads', $this->data($answer)['code'] ?? null, (string) wp_json_encode($answer->get_data()));
        self::assertSame('<p>0 notes</p>', $this->html(['kind' => 'route', 'name' => 'GET /count']));
    }

    public function testAPreviewTakesNoBody(): void
    {
        $answer = $this->preview(['kind' => 'route', 'name' => '/count', 'body' => ['order' => 1]]);

        $said = (string) wp_json_encode($answer->get_data());
        self::assertSame(422, $answer->get_status(), $said);
        self::assertStringContainsString('{"field":"body","message":"This field is not expected."}', $said);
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
