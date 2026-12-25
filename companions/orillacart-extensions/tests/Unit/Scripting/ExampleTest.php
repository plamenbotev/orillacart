<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Dto\Example;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** An example file, read when it is saved: what the format does not name is refused with its place (design 93). */
final class ExampleTest extends TestCase
{
    private const string WHOLE = <<<'JSON'
        {
          "title": "Two parcels on the way",
          "now": "2026-12-25 10:00",
          "settings": { "api_key": "made-up", "count": 3, "live": false },
          "shop": { "shop.orders.find": { "id": 7, "total": { "$money": "9.00" } } },
          "http": [
            {
              "request": { "method": "GET", "url": "https://api.carrier.example/parcels", "query": { "order": "1007" } },
              "response": { "json": { "parcels": [], "extra": {} } }
            }
          ],
          "shows": [{ "kind": "site_block", "name": "tracking", "settings": { "count": 3 } }, { "kind": "slot", "name": "cart_after" }]
        }
        JSON;

    public function testItHoldsASituation(): void
    {
        $example = Example::read('two-parcels', self::WHOLE);

        self::assertSame('Two parcels on the way', $example->title);
        self::assertSame(['api_key' => 'made-up', 'count' => 3, 'live' => false], $example->settings);
        self::assertSame(200, $example->http[0]['response']['status']);
        self::assertEquals(['parcels' => [], 'extra' => EmptyMap::value()], $example->http[0]['response']['json'], '{} reaches the script as {}');
        self::assertSame([['kind' => 'site_block', 'name' => 'tracking', 'given' => ['count' => 3]], ['kind' => 'slot', 'name' => 'cart_after', 'given' => []]], $example->shows);
    }

    public function testATitleIsAllItNeeds(): void
    {
        self::assertSame([], Example::read('new', '{ "title": "A new shop" }')->http);
    }

    #[DataProvider('mistakes')]
    public function testAMistakeIsRefusedWithItsPlace(string $json, string $says): void
    {
        try {
            Example::read('x', $json);
        } catch (ScriptError $e) {
            self::assertStringContainsString($says, $e->getMessage());

            return;
        }
        self::fail('It was read.');
    }

    /** @return iterable<string, array{string, string}> */
    public static function mistakes(): iterable
    {
        $http = static fn(string $request, string $response = '{}'): string => \sprintf('{ "title": "x", "http": [{ "request": %s, "response": %s }] }', $request, $response);
        $get = '{ "method": "GET", "url": "https://a.example/x" }';

        yield 'not JSON' => ['{ "title": "x", }', 'Not JSON'];
        yield 'a list' => ['[1]', 'The file is a map'];
        yield 'no title' => ['{}', 'title is required'];
        yield 'a field misspelt' => ['{ "title": "x", "setings": {} }', 'no field "setings": it takes title, now, settings'];
        yield 'no moment' => ['{ "title": "x", "now": "soonish" }', 'and not "soonish"'];
        yield 'a setting that is a map' => ['{ "title": "x", "settings": { "a": { "b": 1 } } }', 'settings.a is a text'];
        yield 'http as a map' => ['{ "title": "x", "http": { "GET https://a.example": {} } }', 'http is a list'];
        yield 'a method written small' => [$http('{ "method": "get", "url": "https://a.example/x" }'), 'http[0].request.method is one of GET'];
        yield 'no https' => [$http('{ "method": "GET", "url": "http://a.example/x" }'), 'http[0].request.url'];
        yield 'two bodies' => [$http('{ "method": "POST", "url": "https://a.example/x", "json": 1, "body": "1" }'), 'http[0].request has one of json, form, body, not json and body'];
        yield 'a response field misspelt' => [$http($get, '{ "jsn": 1 }'), 'http[0].response has no field "jsn"'];
        yield 'a status that is text' => [$http($get, '{ "status": "200" }'), 'http[0].response.status'];
        yield 'an unknown view' => ['{ "title": "x", "shows": [{ "kind": "blok", "name": "a" }] }', 'shows[0].kind is one of site_block'];
        yield 'what the view is not handed' => ['{ "title": "x", "shows": [{ "kind": "page", "name": "/a", "settings": {} }] }', 'shows[0]: a page takes query, not settings'];
    }
}
