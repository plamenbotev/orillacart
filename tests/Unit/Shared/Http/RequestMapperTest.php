<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Http;

use Nyholm\Psr7\ServerRequest;
use OrillaCart\Coupons\Application\Dto\SaveCoupon;
use OrillaCart\Ordering\Application\Dto\OrderQuery;
use OrillaCart\Platform\I18n\GettextTranslations;
use OrillaCart\Platform\Serialization\SerializerFactory;
use OrillaCart\Platform\Serialization\ValidatorFactory;
use OrillaCart\Returns\Application\Dto\ConfirmWithdrawal;
use OrillaCart\Settings\Application\Dto\UpdateSettings;
use OrillaCart\Shared\Http\HttpException;
use OrillaCart\Shared\Http\Input\RequestMapper;
use PHPUnit\Framework\TestCase;

final class RequestMapperTest extends TestCase
{
    private const array VALID = ['currency' => 'USD', 'fewer_decimals' => 0, 'weight_unit' => 'lb', 'dimension_unit' => 'in'];

    public function testAValidBodyBecomesTheDto(): void
    {
        $dto = $this->mapper()->body($this->request(self::VALID + ['_wpnonce' => 'abc']), UpdateSettings::class);

        self::assertEquals(new UpdateSettings('USD', 0, 'lb', 'in', null, null), $dto);
    }

    public function testAQueryStringBecomesATypedQuery(): void
    {
        $request = new ServerRequest('GET', '/orders')->withQueryParams(['status' => 'on_hold', 'page' => '2', 'per_page' => '50', 'search' => '', '_locale' => 'user']);

        self::assertEquals(new OrderQuery('on_hold', null, null, 2, 50), $this->mapper()->query($request, OrderQuery::class));

        $this->expectException(HttpException::class);
        $this->mapper()->query(new ServerRequest('GET', '/orders')->withQueryParams(['page' => 'two']), OrderQuery::class);
    }

    public function testWrongTypesAreReportedPerField(): void
    {
        self::assertSame(
            [['field' => 'fewer_decimals', 'message' => 'This value should be of type int|null.']],
            $this->violations(['fewer_decimals' => 'two'] + self::VALID),
        );
    }

    public function testMissingFieldsAreReportedPerField(): void
    {
        $violations = $this->violations(['currency' => 'USD']);

        // Fewer decimals may go unsaid: the currency's own.
        self::assertSame(['weight_unit', 'dimension_unit'], array_column($violations, 'field'));
    }

    public function testAListOfIdsTakesOnlyIds(): void
    {
        foreach ([[\INF], ['7'], [1.5], [0], [[1]]] as $ids) {
            try {
                $this->mapper()->map(['code' => 'SPRING', 'kind' => 'percent', 'amount' => '5', 'product_ids' => $ids], SaveCoupon::class);
                self::fail('Expected ' . var_export($ids, true) . ' to be refused.');
            } catch (HttpException $e) {
                self::assertSame(['product_ids[0]'], array_column(\is_array($e->details['violations'] ?? null) ? $e->details['violations'] : [], 'field'));
            }
        }
        self::assertSame([3, 4], $this->mapper()->map(['code' => 'SPRING', 'kind' => 'percent', 'amount' => '5', 'product_ids' => [3, 4]], SaveCoupon::class)->productIds);
    }

    public function testAListLeftOutIsNullAndAnEmptyListIsRefusedWhereEmptyWouldMeanAll(): void
    {
        $withdrawal = ['token' => 'abc', 'name' => 'Ada', 'confirmation_email' => 'ada@example.com'];

        self::assertNull($this->mapper()->map($withdrawal, ConfirmWithdrawal::class)->items, 'left out: every item');
        try {
            $this->mapper()->map($withdrawal + ['items' => []], ConfirmWithdrawal::class);
            self::fail('An empty list of items was taken.');
        } catch (HttpException $e) {
            self::assertSame(['items'], array_column(\is_array($e->details['violations'] ?? null) ? $e->details['violations'] : [], 'field'));
        }
    }

    public function testUnexpectedFieldsAreRefused(): void
    {
        self::assertSame(
            [['field' => 'is_admin', 'message' => 'This field is not expected.']],
            $this->violations(self::VALID + ['is_admin' => true]),
        );
    }

    public function testValidationRulesAreReportedUnderTheJsonName(): void
    {
        $violations = $this->violations(['currency' => 'usd', 'fewer_decimals' => -1] + self::VALID);

        self::assertSame(['currency', 'fewer_decimals'], array_column($violations, 'field'));
        self::assertSame('Use a three-letter currency code such as EUR.', $violations[0]['message']);
    }

    public function testABodyThatIsNotJsonIsABadRequest(): void
    {
        $request = new ServerRequest('PUT', '/settings', [], '{not json');

        try {
            $this->mapper()->body($request, UpdateSettings::class);
            self::fail('Expected a bad request.');
        } catch (HttpException $e) {
            self::assertSame(400, $e->status);
        }
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return list<array{field: string, message: string}>
     */
    private function violations(array $body): array
    {
        try {
            $this->mapper()->body($this->request($body), UpdateSettings::class);
        } catch (HttpException $e) {
            self::assertSame(422, $e->status);
            $violations = $e->details['violations'] ?? null;
            self::assertIsArray($violations);

            /** @var list<array{field: string, message: string}> $violations */
            return $violations;
        }
        self::fail('Expected the input to be refused.');
    }

    /** @param array<string, mixed> $body */
    private function request(array $body): ServerRequest
    {
        return new ServerRequest('PUT', '/settings', ['Content-Type' => 'application/json'], json_encode($body, JSON_THROW_ON_ERROR))
            ->withParsedBody($body);
    }

    private function mapper(): RequestMapper
    {
        $serializers = new SerializerFactory();

        return new RequestMapper($serializers->create(), new ValidatorFactory()->create(), $serializers->nameConverter(), new GettextTranslations());
    }
}
