<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Dto\Example;
use OrillaCartExtensions\Scripting\Application\HttpAnswers;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** Which answer a request gets in a test or a preview: the request is compared with what the example says of it (design 93). */
final class HttpAnswersTest extends TestCase
{
    /** @param array<string, string> $headers */
    #[DataProvider('requests')]
    public function testARequestIsComparedWithWhatIsWritten(string $request, string $url, array $headers, ?string $body, ?string $differs): void
    {
        $answers = self::of(\sprintf('{ "request": { "method": "POST", "url": "https://a.example/x", %s }, "response": { "status": 201 } }', $request));

        if ($differs === null) {
            self::assertSame(201, $answers->answer('POST', $url, $headers, $body)['status']);

            return;
        }
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('The nearest is POST https://a.example/x, but ' . $differs);
        $answers->answer('POST', $url, $headers, $body);
    }

    /** @return iterable<string, array{string, string, array<string, string>, string|null, string|null}> */
    public static function requests(): iterable
    {
        $url = 'https://a.example/x';
        yield 'a query among others' => ['"query": { "order": 7, "all": true }', $url . '?page=2&order=7&all=true', [], null, null];
        yield 'another query' => ['"query": { "order": 7 }', $url . '?order=8', [], null, 'the query "order" is "8" and not "7"'];
        yield 'a query left out' => ['"query": { "order": 7 }', $url, [], null, 'the query "order" is missing'];
        yield 'a header in any case' => ['"headers": { "x-key": "k" }', $url, ['X-Key' => 'k', 'Accept' => '*/*'], null, null];
        yield 'another header' => ['"headers": { "X-Key": "k" }', $url, ['X-Key' => 'live'], null, 'the header "x-key" is "live" and not "k"'];
        yield 'a form' => ['"form": { "a": "1 2" }', $url, [], 'b=2&a=1%202', null];
        yield 'a body' => ['"body": "<a/>"', $url, [], '<b/>', 'the body is another'];
        yield 'JSON, fields beside those written' => ['"json": { "to": { "city": "Sofia" }, "weight": 2 }', $url, [], '{"weight":2.0,"to":{"zip":"1000","city":"Sofia"},"note":null}', null];
        yield 'JSON, a field deep inside' => ['"json": { "to": { "city": "Sofia" } }', $url, [], '{"to":{"city":"Varna"}}', 'json.to.city is "Varna" and not "Sofia"'];
        yield 'JSON, a number that is text' => ['"json": { "weight": 2 }', $url, [], '{"weight":"2"}', 'json.weight is "2" and not 2'];
        yield 'JSON, a list whole' => ['"json": { "ids": [1, 2] }', $url, [], '{"ids":[1,2,3]}', 'json.ids is [1,2,3] and not [1,2]'];
        yield 'JSON, a list for a map' => ['"json": { "ids": {} }', $url, [], '{"ids":[1]}', 'json.ids is not a map'];
        yield 'JSON null' => ['"json": null', $url, [], 'null', null];
        yield 'no body for JSON null' => ['"json": null', $url, [], null, 'the body could not be read as JSON'];
        yield 'an empty body for JSON null' => ['"json": null', $url, [], '', 'the body could not be read as JSON'];
        yield 'broken JSON for JSON null' => ['"json": null', $url, [], '{"id":', 'the body could not be read as JSON'];
        yield 'nothing written of the query' => ['"headers": {}', $url . '?order=8', [], null, null];
    }

    public function testAnswersOfOneRequestComeInOrderAndTheLastRepeats(): void
    {
        $entry = static fn(string $state): string => \sprintf('{ "request": { "method": "GET", "url": "https://a.example/x" }, "response": { "json": { "state": "%s" } } }', $state);
        $answers = self::of($entry('pending') . ',' . $entry('delivered') . ', { "request": { "method": "GET", "url": "https://a.example/*" }, "response": { "status": 404 } }');
        $asked = static fn(): mixed => $answers->answer('GET', 'https://a.example/x', [], null)['json'];

        self::assertSame(['GET https://a.example/x (2 of its 2 answers)', 'GET https://a.example/*'], $answers->unused());
        self::assertSame([['state' => 'pending'], ['state' => 'delivered'], ['state' => 'delivered']], [$asked(), $asked(), $asked()], 'never the answer to anything else');
        self::assertSame(['GET https://a.example/*'], $answers->unused());
        self::assertSame(404, $answers->answer('GET', 'https://a.example/y?z=1', [], null)['status']);
        self::assertSame([], $answers->unused());
    }

    public function testTheOrderOfFieldsDoesNotStartAnotherSequenceOfAnswers(): void
    {
        $answers = self::of(<<<'JSON'
            { "request": { "method": "POST", "url": "https://a.example/x", "json": { "parcel": { "id": 7, "weight": 2 } } }, "response": { "body": "pending" } },
            { "request": { "url": "https://a.example/x", "method": "POST", "json": { "parcel": { "weight": 2.0, "id": 7 } } }, "response": { "body": "delivered" } }
            JSON);
        $ask = static fn(): string => $answers->answer('POST', 'https://a.example/x', [], '{"parcel":{"id":7,"weight":2,"note":"fragile"}}')['body'];

        self::assertSame(['POST https://a.example/x (2 of its 2 answers)'], $answers->unused());
        self::assertSame(['pending', 'delivered', 'delivered'], [$ask(), $ask(), $ask()]);
        self::assertSame([], $answers->unused());
    }

    #[TestWith(['query'])]
    #[TestWith(['json'])]
    public function testLargeIntegerIdsKeepTheirOwnAnswers(string $field): void
    {
        $entry = static fn(string $id, int $status): string => \sprintf(
            '{ "request": { "method": "POST", "url": "https://a.example/x", "%s": { "id": %s } }, "response": { "status": %d } }',
            $field,
            $id,
            $status,
        );
        $first = '1234567890123456789';
        $second = '1234567890123456790';
        $answers = self::of($entry($first, 201) . ',' . $entry($second, 202));
        $ask = static function (string $id) use ($answers, $field): int {
            $url = 'https://a.example/x' . ($field === 'query' ? '?id=' . $id : '');
            $body = $field === 'json' ? '{"id":' . $id . '}' : null;

            return $answers->answer('POST', $url, [], $body)['status'];
        };

        self::assertSame(202, $ask($second));
        self::assertSame(201, $ask($first));
        self::assertSame([], $answers->unused());
    }

    public function testDifferentRequestsKeepTheirOwnAnswers(): void
    {
        $answers = self::of(<<<'JSON'
            { "request": { "method": "POST", "url": "https://a.example/x", "json": { "ids": [1, 2] } }, "response": { "status": 201 } },
            { "request": { "method": "POST", "url": "https://a.example/x", "json": { "ids": [2, 1] } }, "response": { "status": 202 } },
            { "request": { "method": "POST", "url": "https://a.example/x", "json": {} }, "response": { "status": 400 } }
            JSON);
        $ask = static fn(string $body): int => $answers->answer('POST', 'https://a.example/x', [], $body)['status'];

        self::assertSame(201, $ask('{"ids":[1,2]}'));
        self::assertSame(202, $ask('{"ids":[2,1]}'));
        self::assertSame(400, $ask('{"other":true}'));
        self::assertSame([], $answers->unused());
    }

    public function testATestsOwnMapGoesOverItsExample(): void
    {
        $example = Example::read('x', '{ "title": "x", "http": [{ "request": { "method": "GET", "url": "https://a.example/x" }, "response": { "status": 500 } }] }');
        $answers = new HttpAnswers(['https://a.example/*' => ['status' => 201], 'GET https://a.example/y' => ['status' => 202]], $example);

        self::assertSame(201, $answers->answer('GET', 'https://a.example/x', [], null)['status']);
        self::assertSame(202, $answers->answer('GET', 'https://a.example/y', [], null)['status'], 'the exact key before the start of one');
    }

    public function testAnotherAddressIsNotTheNearest(): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessageMatches('/to its example\z/');
        self::of('{ "request": { "method": "GET", "url": "https://a.example/x" }, "response": {} }')->answer('GET', 'https://b.example/', [], null);
    }

    private static function of(string $http): HttpAnswers
    {
        return new HttpAnswers([], Example::read('x', \sprintf('{ "title": "x", "http": [%s] }', $http)));
    }
}
