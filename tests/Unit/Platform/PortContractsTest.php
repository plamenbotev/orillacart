<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Agents\Application\UsedSignatures;
use OrillaCart\Jobs\Application\JobQueue;
use OrillaCart\Search\Application\SearchIndex;
use OrillaCart\Shipping\Application\DeliveryBookings;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * The fakes are as strict as the real thing (design 79, PLAN 1068): a port with a real and a fake side has one
 * contract, an abstract test in tests/Fixtures, run on the fake in the unit tests and on the real side in the
 * integration tests. A fake whose behaviour drifts from the real one then fails where both are held to it.
 */
final class PortContractsTest extends TestCase
{
    /** The ports whose fakes stand in for the real thing in most unit tests: each has its contract. */
    private const array HELD = [JobQueue::class, ClockInterface::class, DeliveryBookings::class, UsedSignatures::class, SearchIndex::class];

    /**
     * What the tests implement only to be the subject of the code under test, not to stand in for the shop's own
     * side: a payment provider or a carrier an extension adds, a job's handler. The shop's own implementations are
     * other providers, so no contract can hold them alike.
     */
    private const array NOT_STAND_INS = [
        'OrillaCart\\Extension\\Payment\\PaymentGateway',
        'OrillaCart\\Extension\\Payment\\HandlesReturns',
        'OrillaCart\\Extension\\Payment\\ConfirmsNotifications',
        'OrillaCart\\Extension\\Shipping\\ShippingMethod',
        'OrillaCart\\Extension\\Shipping\\OffersPickupPoints',
        'OrillaCart\\Extension\\Shipping\\CreatesShipments',
        'OrillaCart\\Extension\\Shipping\\TracksShipments',
        'OrillaCart\\Extension\\TestsSettings',
        'OrillaCart\\Jobs\\Application\\JobHandler',
        'OrillaCart\\Jobs\\Application\\JobHandlers',
    ];

    /**
     * The ports with a real side in src and a fake in tests/Fixtures that no contract holds alike yet (PLAN 1160):
     * the work left, in the order of what a drift would cost (orders, stock, payments, coupons, cart, customers,
     * shipping, then the rest). Not a baseline: a port leaves the list when its contract is written, and the test
     * fails while a covered port stays on it or a new fake's port is missing from it.
     */
    private const array NOT_YET_HELD = [
        'OrillaCart\\Ordering\\Application\\OrderLinks',
        'OrillaCart\\Ordering\\Application\\OrderLookups',
        'OrillaCart\\Payment\\Application\\PayPal\\PayPalApi',
        'OrillaCart\\Payment\\Application\\PaymentUrls',
        'OrillaCart\\Payment\\Application\\Stripe\\StripeApi',
        'OrillaCart\\Cart\\Application\\CartLinks',
        'OrillaCart\\Customers\\Application\\AccountLinks',
        'OrillaCart\\Customers\\Application\\AccountMail',
        'OrillaCart\\Customers\\Application\\Accounts',
        'OrillaCart\\Customers\\Domain\\CustomerSettingsRepository',
        'OrillaCart\\Shipping\\Application\\RateCache',
        'OrillaCart\\Agents\\Application\\AgentActivityLog',
        'OrillaCart\\Agents\\Domain\\AgentCheckoutRepository',
        'OrillaCart\\Assistant\\Application\\CallApprovals',
        'OrillaCart\\Audit\\Domain\\ChangeRecordRepository',
        'OrillaCart\\Catalog\\Application\\ProductPosts',
        'OrillaCart\\Catalog\\Domain\\AttributeSetRepository',
        'OrillaCart\\Catalog\\Domain\\PriceHistoryRepository',
        'OrillaCart\\Catalog\\Domain\\PriceRuleRepository',
        'OrillaCart\\Catalog\\Domain\\ProductContent',
        'OrillaCart\\Catalog\\Domain\\ProductRepository',
        'OrillaCart\\Checkout\\Application\\ConfirmedEmails',
        'OrillaCart\\Checkout\\Application\\EmailConfirmationLinks',
        'OrillaCart\\Checkout\\Application\\ShopperLocks',
        'OrillaCart\\Exchange\\Application\\ColumnNames',
        'OrillaCart\\Exchange\\Domain\\ExportChoices',
        'OrillaCart\\Exchange\\Domain\\ProductImportRepository',
        'OrillaCart\\Extension\\Marketing\\ForgetsSubscribers',
        'OrillaCart\\Extension\\Marketing\\MailingList',
        'OrillaCart\\Forms\\Domain\\FormRepository',
        'OrillaCart\\Forms\\Domain\\FormUploadRepository',
        'OrillaCart\\Geography\\Domain\\CountryRepository',
        'OrillaCart\\GiftCards\\Application\\GiftCardMail',
        'OrillaCart\\GiftCards\\Domain\\GiftCardRepository',
        'OrillaCart\\GiftCards\\Domain\\GiftCardSettingsRepository',
        'OrillaCart\\Invoicing\\Application\\InvoiceLinks',
        'OrillaCart\\Invoicing\\Application\\InvoicePdfs',
        'OrillaCart\\Invoicing\\Domain\\InvoiceRepository',
        'OrillaCart\\Invoicing\\Domain\\InvoiceSettingsRepository',
        'OrillaCart\\Jobs\\Application\\FailedJobs',
        'OrillaCart\\Jobs\\Application\\JobContext',
        'OrillaCart\\Jobs\\Application\\WorkerRegistry',
        'OrillaCart\\Newsletter\\Application\\ConfirmLinks',
        'OrillaCart\\Newsletter\\Domain\\NewsletterSettingsRepository',
        'OrillaCart\\Newsletter\\Domain\\SubscriberRepository',
        'OrillaCart\\Notifications\\Application\\Mailer',
        'OrillaCart\\Notifications\\Application\\Site',
        'OrillaCart\\Notifications\\Domain\\AlertedStock',
        'OrillaCart\\Notifications\\Domain\\BackInStockRequests',
        'OrillaCart\\Notifications\\Domain\\EmailSettingsRepository',
        'OrillaCart\\Notifications\\Domain\\EmailTemplateRepository',
        'OrillaCart\\Notifications\\Domain\\QueuedMails',
        'OrillaCart\\Notifications\\Domain\\SentEmails',
        'OrillaCart\\Platform\\Pdf\\InvoiceFonts',
        'OrillaCart\\Reports\\Application\\ReportStore',
        'OrillaCart\\Returns\\Application\\WithdrawalLinks',
        'OrillaCart\\Returns\\Domain\\ReturnRepository',
        'OrillaCart\\Reviews\\Domain\\ReviewSettingsRepository',
        'OrillaCart\\Reviews\\Domain\\ReviewStore',
        'OrillaCart\\Scripting\\Application\\ScriptStore',
        'OrillaCart\\Search\\Application\\ProductTexts',
        'OrillaCart\\Search\\Domain\\CategoryFiltersRepository',
        'OrillaCart\\Search\\Domain\\SearchFilterRepository',
        'OrillaCart\\Settings\\Application\\CurrencyChoice',
        'OrillaCart\\Settings\\Application\\ShopCalendar',
        'OrillaCart\\Settings\\Domain\\CurrencySettingsRepository',
        'OrillaCart\\Settings\\Domain\\LegalSettingsRepository',
        'OrillaCart\\Settings\\Domain\\OpeningRepository',
        'OrillaCart\\Settings\\Domain\\SettingsRepository',
        'OrillaCart\\Shared\\Extension\\ClosedFailures',
        'OrillaCart\\Shared\\Extension\\InstalledExtensions',
        'OrillaCart\\Shared\\Files\\PrivateFiles',
        'OrillaCart\\Shared\\Http\\Security\\Authorization',
        'OrillaCart\\Shared\\Http\\Security\\CsrfProtection',
        'OrillaCart\\Shared\\Http\\Security\\RateLimiter',
        'OrillaCart\\Shared\\I18n\\ContentLanguages',
        'OrillaCart\\Shared\\Lifecycle\\AfterResponse',
        'OrillaCart\\Shared\\Lifecycle\\Languages',
        'OrillaCart\\Shared\\Persistence\\LoadedEntities',
        'OrillaCart\\Shared\\Persistence\\OnceKept',
        'OrillaCart\\Shared\\Persistence\\Transactions',
        'OrillaCart\\Shared\\Users\\ShopManagers',
        'OrillaCart\\Shared\\Users\\StaffRoleStore',
        'OrillaCart\\Shared\\Users\\StaffRoles',
        'OrillaCart\\Shared\\Users\\UserNames',
        'OrillaCart\\Shared\\View\\EditedTemplates',
        'OrillaCart\\Storefront\\Domain\\StorefrontSettingsRepository',
        'OrillaCart\\Tax\\Application\\ExemptionMail',
        'OrillaCart\\Tax\\Application\\TaxQuoteCache',
        'OrillaCart\\Tax\\Application\\VatRegistry',
        'OrillaCart\\Tax\\Domain\\ImportRegistrationsRepository',
        'OrillaCart\\Tax\\Domain\\TaxExemptionRepository',
        'OrillaCart\\Tax\\Domain\\TaxGroupRepository',
        'OrillaCart\\Tax\\Domain\\TaxRefundReports',
        'OrillaCart\\Tax\\Domain\\TaxSettingsRepository',
        'OrillaCart\\Translations\\Application\\PagesItsIds',
        'OrillaCart\\Translations\\Application\\TranslatableTypes',
        'OrillaCart\\Translations\\Application\\TranslationPackageSource',
        'OrillaCart\\Translations\\Application\\TranslationService',
        'OrillaCart\\Translations\\Domain\\TranslationRepository',
    ];

    public function testEveryContractRunsOnTheFakeAndOnTheRealSide(): void
    {
        $unrun = [];
        foreach (self::contracts() as $contract => $port) {
            $short = substr($contract, (int) strrpos($contract, '\\') + 1);
            foreach (['Unit', 'Integration'] as $suite) {
                if (self::subclassesIn($suite, $short) === []) {
                    $unrun[] = "{$short} ({$port}) has no test in tests/{$suite}";
                }
            }
        }

        self::assertGreaterThanOrEqual(\count(self::HELD), \count(self::contracts()), 'the test finds the contracts');
        self::assertSame([], $unrun, 'a contract runs on the fake (tests/Unit) and on the real side (tests/Integration)');
    }

    public function testThePortsWhoseFakesTheUnitTestsLeanOnHaveAContract(): void
    {
        self::assertSame([], array_values(array_diff(self::HELD, self::contracts())), 'write an abstract *Contract test in tests/Fixtures for the port, as JobQueueContract is');
    }

    /**
     * Every port the shop implements in src and a test fake implements in tests/Fixtures has its contract, or is
     * named as not held yet: a new fake of a real port shows here, and so does a contract written for a listed one.
     */
    public function testEveryFakeOfARealPortHasItsContract(): void
    {
        $real = [];
        foreach (self::files('src') as $source) {
            foreach (self::implemented($source) as $port) {
                $real[$port] = true;
            }
        }
        $faked = [];
        foreach (self::files('tests/Fixtures') as $source) {
            foreach (self::implemented($source) as $port) {
                if (isset($real[$port]) && str_starts_with($port, 'OrillaCart\\') && !\in_array($port, self::NOT_STAND_INS, true)) {
                    $faked[$port] = true;
                }
            }
        }
        $held = array_values(self::contracts());
        $unheld = array_values(array_diff(array_keys($faked), $held));
        sort($unheld);
        $listed = self::NOT_YET_HELD;
        sort($listed);

        self::assertSame([], array_values(array_diff($unheld, $listed)), 'a fake of a real port without a contract: write its *Contract in tests/Fixtures and run it on both sides, as OrderRepositoryContract is');
        self::assertSame([], array_values(array_diff($listed, $unheld)), 'held now, or no longer faked: take it off NOT_YET_HELD');
    }

    /**
     * @return iterable<string> the source of each PHP file under the folder
     */
    private static function files(string $folder): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 3) . '/' . $folder, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                yield (string) file_get_contents($file->getPathname());
            }
        }
    }

    /**
     * @return list<string> the interfaces the file's classes implement, by their full names
     */
    private static function implemented(string $source): array
    {
        $namespace = preg_match('/^namespace ([^;]+);/m', $source, $found) === 1 ? $found[1] : '';
        $imported = [];
        preg_match_all('/^use ([\\\\\w]+)(?: as (\w+))?;/m', $source, $uses, \PREG_SET_ORDER);
        foreach ($uses as $use) {
            $imported[($use[2] ?? '') !== '' ? $use[2] : substr($use[1], (int) strrpos('\\' . $use[1], '\\'))] = $use[1];
        }
        preg_match_all('/^(?:final |readonly |abstract )*class \w+[^{]*?implements([^{]+)\{/ms', $source, $classes);
        $ports = [];
        foreach ($classes[1] as $list) {
            foreach (array_filter(array_map(trim(...), explode(',', $list)), static fn(string $name): bool => $name !== '') as $name) {
                $parts = explode('\\', $name, 2);
                $first = $parts[0];
                $rest = $parts[1] ?? null;
                $ports[] = match (true) {
                    str_starts_with($name, '\\') => ltrim($name, '\\'),
                    isset($imported[$first]) => $imported[$first] . ($rest === null ? '' : '\\' . $rest),
                    default => $namespace . '\\' . $name,
                };
            }
        }

        return $ports;
    }

    /**
     * @return array<class-string, string> each contract in tests/Fixtures, with the port its first abstract method returns
     */
    private static function contracts(): array
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/Fixtures', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), 'Contract.php')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match('/^namespace ([^;]+);/m', $source, $namespace) !== 1 || preg_match('/^abstract class (\w+Contract) extends TestCase/m', $source, $class) !== 1) {
                continue;
            }
            /** @var class-string $contract */
            $contract = $namespace[1] . '\\' . $class[1];
            foreach (new \ReflectionClass($contract)->getMethods() as $method) {
                $type = $method->getReturnType();
                if ($method->isAbstract() && $type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                    $found[$contract] = $type->getName();

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * @return list<string> the test files of the suite that extend the contract
     */
    private static function subclassesIn(string $suite, string $contract): array
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/' . $suite, \FilesystemIterator::SKIP_DOTS));
        $found = [];
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php' && preg_match('/^final class \w+ extends ' . $contract . '\b/m', (string) file_get_contents($file->getPathname())) === 1) {
                $found[] = $file->getFilename();
            }
        }

        return $found;
    }
}
