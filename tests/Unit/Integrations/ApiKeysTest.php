<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Integrations;

use OrillaCart\Integrations\Application\ApiKeys;
use OrillaCart\Integrations\Application\Dto\CreateApiKey;
use OrillaCart\Integrations\Domain\ApiKey;
use OrillaCart\Integrations\Domain\ApiKeyScope;
use OrillaCart\Integrations\Domain\IntegrationRuleViolation;
use OrillaCart\Integrations\Domain\KeyHolder;
use OrillaCart\Shared\Domain\IssuedTokens;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shared\FixedShopManagers;
use OrillaCart\Tests\Fixtures\Shared\FixedStaffRoles;
use OrillaCart\Tests\Fixtures\Shared\FixedUserNames;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ApiKeysTest extends TestCase
{
    private InMemoryApiKeys $repository;
    private MockClock $clock;
    private ApiKeys $keys;
    private FixedStaffRoles $roles;
    private FixedShopManagers $staff;

    protected function setUp(): void
    {
        $this->repository = new InMemoryApiKeys();
        $this->clock = new MockClock('2026-10-21 08:00:00 UTC');
        $this->keys = new ApiKeys($this->repository, new FixedUserNames([1 => 'Ada']), $this->clock, $this->roles = new FixedStaffRoles(), $this->staff = new FixedShopManagers([1, 2]), new ImmediateTransactions());
    }

    public function testAKeyIsHeldToAStaffRoleItsMakerNames(): void
    {
        $created = $this->keys->create(new CreateApiKey('Order desk\'s assistant', 'read_write', FixedStaffRoles::ORDER_DESK, 'assistant'), 1);

        self::assertSame(FixedStaffRoles::ORDER_DESK, $created->apiKey->role);
        self::assertSame(FixedStaffRoles::ORDER_DESK, $this->keys->authenticate($created->key)?->role);
    }

    /** PLAN 1128: the key's secret is kept by the one digest of tokens; a key made before still opens. */
    public function testAKeyIsKeptByTheTokensDigestAndOneMadeBeforeStillOpens(): void
    {
        $created = $this->keys->create(new CreateApiKey('Desk', 'read', FixedStaffRoles::ORDER_DESK, 'integration'), 1);
        self::assertNotNull($this->repository->withHash(IssuedTokens::digest($created->key)));

        // The digest a key made before PLAN 1128 was kept by: sha256 of the secret, in hex.
        $secret = 'oc_' . str_repeat('ab', 20);
        $this->repository->save(new ApiKey('Before', 1, ApiKeyScope::Read, substr($secret, 0, 11), '07738c1e59b4c371ffa929f4226cfc8a55b7ee577290214b2d9afaf240a76943', $this->clock->now(), FixedStaffRoles::ORDER_DESK));
        self::assertSame('Before', $this->keys->authenticate($secret)?->name);
    }

    public function testThereIsNoRoleAKeyGetsUnasked(): void
    {
        foreach (['', 'administrator', 'editor', 'orillacart_gone'] as $role) {
            try {
                $this->keys->create(new CreateApiKey('Script', 'read', $role, 'integration'), 1);
                self::fail("A key was made with the role \"{$role}\".");
            } catch (IntegrationRuleViolation $e) {
                self::assertSame('orillacart_unknown_key_role', $e->errorCode);
            }
        }
        self::assertSame([], $this->repository->keys);
    }

    public function testNobodyGivesAKeyMoreThanTheyHold(): void
    {
        // The second manager works the order desk: orders, and looking at customers and the catalog.
        $this->staff->rights[2] = $this->roles->roles[FixedStaffRoles::ORDER_DESK]['capabilities'];

        self::assertSame([FixedStaffRoles::ORDER_DESK], array_column($this->keys->roles(2), 'slug'));
        self::assertSame([FixedStaffRoles::MANAGER, FixedStaffRoles::ORDER_DESK], array_column($this->keys->roles(1), 'slug'));
        self::assertSame(FixedStaffRoles::ORDER_DESK, $this->keys->create(new CreateApiKey('Mine', 'read', FixedStaffRoles::ORDER_DESK, 'integration'), 2)->apiKey->role);
        try {
            $this->keys->create(new CreateApiKey('Everything', 'read', FixedStaffRoles::MANAGER, 'integration'), 2);
            self::fail('An order desk made a shop manager\'s key.');
        } catch (IntegrationRuleViolation $e) {
            self::assertSame('orillacart_key_role_too_wide', $e->errorCode);
        }
        try {
            $this->keys->connect('https://app.example/client', 'App', 2, ApiKeyScope::Read, FixedStaffRoles::MANAGER);
            self::fail('An order desk connected an app as a shop manager.');
        } catch (IntegrationRuleViolation $e) {
            self::assertSame('orillacart_key_role_too_wide', $e->errorCode);
        }
    }

    /** A yes on the consent page is to what the page says, not to what was chosen for an earlier one. */
    public function testConnectingAnAppAgainStartsItsAssistantFromTheDefaults(): void
    {
        $connect = fn(): int => $this->keys->connect('https://app.example/client', 'App', 1, ApiKeyScope::ReadWrite, FixedStaffRoles::MANAGER);
        $id = $connect();
        $this->keys->chooseForAssistant($id, ['ask' => [], 'risks' => ['money']], 1, false);
        self::assertSame(['ask' => [], 'risks' => ['money']], $this->keys->assistant($id, 1, false));

        self::assertSame($id, $connect());
        self::assertNull($this->keys->assistant($id, 1, false), 'it asks about everything again');
        self::assertSame('assistant', $this->keys->all(1, true)[0]->holder, 'an app that connects so is an assistant\'s');
    }

    public function testAKeySaysWhoHoldsItAndOnlyAnAssistantsHasAnAssistantToChooseFor(): void
    {
        $app = $this->keys->create(new CreateApiKey('Accounting', 'read_write', FixedStaffRoles::MANAGER, 'integration'), 1);
        $assistant = $this->keys->create(new CreateApiKey('Claude', 'read_write', FixedStaffRoles::MANAGER, 'assistant'), 1);

        self::assertSame(KeyHolder::Integration, $this->keys->authenticate($app->key)?->holder);
        self::assertSame(KeyHolder::Assistant, $this->keys->authenticate($assistant->key)?->holder);
        $this->keys->chooseForAssistant($assistant->apiKey->id, ['ask' => []], 1, false);
        try {
            $this->keys->chooseForAssistant($app->apiKey->id, ['ask' => []], 1, false);
            self::fail('An integration\'s key was given an assistant\'s choices.');
        } catch (IntegrationRuleViolation $e) {
            self::assertSame('orillacart_not_an_assistants_key', $e->errorCode);
        }
    }

    public function testAKeyIsShownOnceAndOnlyItsHashKept(): void
    {
        $created = $this->keys->create(new CreateApiKey('Accounting', 'read', FixedStaffRoles::MANAGER, 'integration'), 1);

        self::assertMatchesRegularExpression(ApiKeys::PATTERN, $created->key);
        self::assertSame(substr($created->key, 0, 11), $created->apiKey->prefix);
        self::assertSame(['Accounting', 'Ada', 'read'], [$created->apiKey->name, $created->apiKey->user, $created->apiKey->scope]);
        $stored = new \ReflectionProperty(ApiKey::class, 'hash');
        self::assertSame(hash('sha256', $created->key), $stored->getValue($this->repository->keys[0]));
    }

    public function testAKeyActsAsWhoMadeItUntilRevoked(): void
    {
        $created = $this->keys->create(new CreateApiKey('Warehouse', 'read_write', FixedStaffRoles::MANAGER, 'integration'), 1);

        $key = $this->keys->authenticate($created->key);
        self::assertNotNull($key);
        self::assertSame([1, ApiKeyScope::ReadWrite], [$key->userId, $key->scope]);
        self::assertSame('2026-10-21T08:00:00+00:00', $this->keys->all(1, false)[0]->lastUsedAt);
        self::assertNull($this->keys->authenticate('oc_' . str_repeat('0', 40)), 'a key the shop never made');
        self::assertNull($this->keys->authenticate('Bearer nonsense'));

        $this->keys->revoke($created->apiKey->id, 1, false);
        self::assertNull($this->keys->authenticate($created->key));
        $this->expectException(IntegrationRuleViolation::class);
        $this->keys->revoke($created->apiKey->id, 1, false);
    }

    public function testAKeyIsManagedOnlyByWhoMadeItOrAnAdministrator(): void
    {
        $admins = $this->keys->create(new CreateApiKey('Administrator\'s assistant', 'read_write', FixedStaffRoles::MANAGER, 'assistant'), 1);
        $managers = $this->keys->create(new CreateApiKey('Manager\'s assistant', 'read_write', FixedStaffRoles::MANAGER, 'assistant'), 2);
        $id = $admins->apiKey->id;

        self::assertSame([$managers->apiKey->id], array_map(static fn($key): int => $key->id, $this->keys->all(2, false)), 'a manager lists their own');
        self::assertCount(2, $this->keys->all(1, true), 'an administrator lists every key');
        foreach ([
            fn() => $this->keys->chooseForAssistant($id, ['ask' => []], 2, false),
            fn() => $this->keys->assistant($id, 2, false),
            fn() => $this->keys->revoke($id, 2, false),
        ] as $attempt) {
            try {
                $attempt();
                self::fail('Another manager reached the administrator\'s key.');
            } catch (IntegrationRuleViolation $e) {
                self::assertSame('There is no such key.', $e->getMessage(), 'as for a key that is not there');
            }
        }
        self::assertNull($this->keys->assistant($id, 1, false), 'its choices are as they were');
        self::assertNotNull($this->keys->authenticate($admins->key), 'and it still works');

        $this->keys->chooseForAssistant($managers->apiKey->id, ['ask' => []], 1, true);
        self::assertSame(['ask' => []], $this->keys->assistant($managers->apiKey->id, 2, false), 'an administrator manages any key');
        $this->keys->revoke($managers->apiKey->id, 1, true);
        self::assertNull($this->keys->authenticate($managers->key));
    }

    public function testAUseIsSavedAtMostOnceAMinute(): void
    {
        $created = $this->keys->create(new CreateApiKey('Script', 'read', FixedStaffRoles::MANAGER, 'integration'), 1);
        $this->keys->authenticate($created->key);
        $saves = $this->repository->saves;
        $this->clock->sleep(30);
        $this->keys->authenticate($created->key);
        self::assertSame($saves, $this->repository->saves);
        $this->clock->sleep(31);
        $this->keys->authenticate($created->key);
        self::assertSame($saves + 1, $this->repository->saves);
    }
}
