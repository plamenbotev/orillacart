<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Audit;

use OrillaCart\Audit\Application\ChangeLog;
use OrillaCart\Audit\Application\Dto\ChangeLogQuery;
use OrillaCart\Audit\Application\Dto\RecordedChange;
use OrillaCart\Audit\Application\KeptValues;
use OrillaCart\Extension\Setting;
use OrillaCart\Shared\Extension\SettingValues;
use OrillaCart\Shared\Security\SecretKeys;
use OrillaCart\Shared\Users\UserNames;
use OrillaCart\Tests\Fixtures\Audit\InMemoryChangeRecords;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ChangeLogTest extends TestCase
{
    public function testSecretsAreBlankedOutAndTheAreaIsTheRoutesFirstPart(): void
    {
        $records = new InMemoryChangeRecords();
        $records->transactions = $transactions = new ImmediateTransactions();
        $log = new ChangeLog($records, new class implements UserNames {
            public function names(array $ids): array
            {
                return [1 => 'Ada'];
            }
        }, new MockClock('2026-10-21 08:00:00 UTC'), $transactions);
        // The gateway's settings were checked against what it declares while the request was handled.
        SettingValues::accept([new Setting('client_id', 'Client ID'), new Setting('client_secret', 'Secret', Setting::SECRET), new Setting('webhook_id', 'Webhook ID'), new Setting('api_key', 'Key')], [], [], 'PayPal');

        $log->record(RecordedChange::by(1, 'PUT', '/payment-methods/{gateway}', '/payment-methods/paypal', [
            'name' => 'PayPal',
            'settings' => ['client_id' => 'abc', 'client_secret' => 's3cret', 'webhook_id' => '', 'api_key' => null],
            'password' => 'hunter2',
            'key' => 'k',
        ]));

        $view = $log->page(new ChangeLogQuery())->records[0];
        self::assertSame(['Ada', 'payment-methods', 'PUT /payment-methods/{gateway}'], [$view->user, $view->area, $view->route]);
        self::assertSame(['name' => 'PayPal', 'settings' => ['client_id' => 'abc', 'client_secret' => '••••', 'webhook_id' => '', 'api_key' => null], 'password' => '••••', 'key' => '••••'], $view->values, 'an empty secret says it was emptied');
    }

    public function testASettingDeclaredSecretIsBlankedOutWhateverItsName(): void
    {
        $records = new InMemoryChangeRecords();
        $records->transactions = $transactions = new ImmediateTransactions();
        $log = new ChangeLog($records, new class implements UserNames {
            public function names(array $ids): array
            {
                return [];
            }
        }, new MockClock('2026-10-21 08:00:00 UTC'), $transactions);
        // The extension's settings were checked against what it declares while the request was handled.
        SettingValues::accept([new Setting('merchant_pin', 'PIN', Setting::SECRET), new Setting('signing_salt', 'Salt', Setting::SECRET), new Setting('shop_id', 'Shop', Setting::TEXT)], [], [], 'ERP');

        $log->record(RecordedChange::by(1, 'PUT', '/addons/extensions/{id}/settings', '/addons/extensions/erp/settings', ['settings' => ['merchant_pin' => '1234', 'signing_salt' => 'NaCl', 'shop_id' => '7']]));

        self::assertSame(['settings' => ['merchant_pin' => '••••', 'signing_salt' => '••••', 'shop_id' => '7']], $log->page(new ChangeLogQuery())->records[0]->values);
    }

    public function testASettingTheRequestDidNotDeclareIsBlankedOut(): void
    {
        SecretKeys::reset();
        $records = new InMemoryChangeRecords();
        $records->transactions = $transactions = new ImmediateTransactions();
        $log = new ChangeLog($records, new class implements UserNames {
            public function names(array $ids): array
            {
                return [];
            }
        }, new MockClock('2026-10-21 08:00:00 UTC'), $transactions);

        $log->record(RecordedChange::by(1, 'PUT', '/addons/extensions/{id}/settings', '/addons/extensions/erp/settings', ['note' => 'kept', 'settings' => ['access_code' => '1234', 'empty' => '', 'off' => false]]));

        self::assertSame(['note' => 'kept', 'settings' => ['access_code' => '••••', 'empty' => '', 'off' => false]], $log->page(new ChangeLogQuery())->records[0]->values, 'no declaration read: a value could be a secret, whatever its name');
    }

    public function testWhatIsTooLongIsNotKeptButTheChangeIs(): void
    {
        $records = new InMemoryChangeRecords();
        $records->transactions = $transactions = new ImmediateTransactions();
        new ChangeLog($records, new class implements UserNames {
            public function names(array $ids): array
            {
                return [];
            }
        }, new MockClock(), $transactions)->record(RecordedChange::by(null, 'POST', '/products/import', '/products/import', ['csv' => str_repeat('x', 10000)]));

        self::assertSame(['_' => 'Too long to keep.'], $records->records[0]->values());
        self::assertSame('', $records->records[0]->userName());
    }

    public function testOfWhatIsAboutPeopleOnlyTheFieldsAreKept(): void
    {
        $sent = [
            ['PUT', '/orders/{id}/contact', ['billing' => ['first_name' => 'Ada', 'email' => 'ada@example.com'], 'phone' => '']],
            ['POST', '/orders/{id}/notes', ['text' => 'Ada rang', 'tags' => ['ada'], 'ada@example.com' => 1, 'Ada Lovelace' => 'x']],
            ['POST', '/gift-cards', ['recipient_email' => 'ada@example.com']],
            ['POST', '/emails/{name}/test', ['to' => 'ada@example.com']],
            ['PUT', '/{kind}/{id}/extensions/{extension}', ['fields' => ['birthday' => '1815-12-10']]],
            ['POST', '/an-area-of-tomorrow', ['name' => 'Ada']],
        ];

        self::assertSame([
            ['billing' => ['first_name' => '(not kept)', 'email' => '(not kept)'], 'phone' => '(not kept)'],
            ['text' => '(not kept)', 'tags' => '(not kept)'],
            ['recipient_email' => '(not kept)'],
            ['to' => '(not kept)'],
            ['fields' => ['birthday' => '(not kept)']],
            ['name' => '(not kept)'],
        ], array_map(static fn(array $change): array => KeptValues::of(...$change), $sent));
    }

    public function testHowMuchAndWhichStateAreKeptAndNoWords(): void
    {
        self::assertSame(['amount' => '50', 'kind' => 'percent', 'ends_at' => '2027-01-31T00:00:00+00:00', 'usage_limit' => null, 'code' => '(not kept)', 'description' => '(not kept)'], KeptValues::of('PUT', '/coupons/{id}', ['amount' => '50', 'kind' => 'percent', 'ends_at' => '2027-01-31T00:00:00+00:00', 'usage_limit' => null, 'code' => 'ADA50', 'description' => 'For Ada']));
        self::assertSame(['amount' => '-12.50', 'note' => '(not kept)'], KeptValues::of('POST', '/customers/{id}/store-credit', ['amount' => '-12.50', 'note' => 'Ada rang']));
        self::assertSame(['status' => '(not kept)', 'amount' => '(not kept)'], KeptValues::of('PUT', '/orders/{id}/status', ['status' => 'Ada Lovelace', 'amount' => "5\n"]), 'words where a fact belongs');
        self::assertSame(['amount' => '(not kept)'], KeptValues::of('POST', '/addons/x/loyalty/points', ['amount' => '5']), 'an add-on\'s field may mean anything');
    }

    public function testWhatIsAboutTheShopIsKeptAsSent(): void
    {
        foreach ([['PUT', '/tax/groups/{id}'], ['PUT', '/emails/{name}'], ['PUT', '/gift-cards/settings'], ['POST', '/wp/v2/product/{id}']] as [$method, $route]) {
            self::assertSame(['name' => 'Books'], KeptValues::of($method, $route, ['name' => 'Books']), $route);
        }
    }

    public function testACallThatEndedBadlySaysSoAndKeepsNoneOfWhatItWasGiven(): void
    {
        $records = new InMemoryChangeRecords();
        $records->transactions = $transactions = new ImmediateTransactions();
        new ChangeLog($records, self::createStub(UserNames::class), new MockClock(), $transactions)
            ->record(RecordedChange::by(1, 'CALL', '/assistant/loyalty_add', '/assistant/loyalty_add', ['call_ended' => 'well', 'email' => 'ada@example.com'])->via('assistant', 'Robot')->ended('refused'));

        self::assertSame(['call_ended' => 'refused', 'email' => '(not kept)'], $records->records[0]->values());
        self::assertSame(['assistant', 'Robot'], [$records->records[0]->via(), $records->records[0]->keyName()]);
    }
}
