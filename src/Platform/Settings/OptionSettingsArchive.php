<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Settings;

use OrillaCart\Customers\Domain\CustomerSettingsRepository;
use OrillaCart\Customers\Infrastructure\WordPress\OptionCustomerSettingsRepository;
use OrillaCart\Exchange\Domain\ExportChoices;
use OrillaCart\Exchange\Domain\ExportKind;
use OrillaCart\Exchange\Infrastructure\WordPress\OptionExportChoices;
use OrillaCart\Invoicing\Domain\InvoiceSettingsRepository;
use OrillaCart\Invoicing\Infrastructure\WordPress\OptionInvoiceSettingsRepository;
use OrillaCart\Newsletter\Domain\NewsletterSettingsRepository;
use OrillaCart\Newsletter\Infrastructure\WordPress\OptionNewsletterSettingsRepository;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionEmailLookRepository;
use OrillaCart\Notifications\Infrastructure\WordPress\OptionEmailSettingsRepository;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Files\WebServerFileDelivery;
use OrillaCart\Reviews\Domain\ReviewSettingsRepository;
use OrillaCart\Reviews\Infrastructure\WordPress\OptionReviewSettingsRepository;
use OrillaCart\Search\Domain\EngineSettingsRepository;
use OrillaCart\Search\Domain\SearchEngine;
use OrillaCart\Search\Infrastructure\WordPress\OptionEngineSettingsRepository;
use OrillaCart\Settings\Application\SettingsArchive;
use OrillaCart\Settings\Domain\CurrencySettingsRepository;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionCurrencySettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Shared\Files\DeliveryMethod;
use OrillaCart\Shared\Files\DeliverySettings;
use OrillaCart\Shared\Files\FileDelivery;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Security\SecretKeys;
use OrillaCart\Storefront\Domain\StorefrontSettingsRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionStorefrontSettingsRepository;
use OrillaCart\Tax\Domain\ImportRegistrationsRepository;
use OrillaCart\Tax\Domain\NexusThresholdsRepository;
use OrillaCart\Tax\Domain\TaxSettingsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionImportRegistrationsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionNexusThresholdsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionTaxSettingsRepository;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * The settings each screen saves, as their options hold them: the shop's, tax, emails and their look, invoices, customers, the
 * newsletter, reviews, the storefront, export columns, downloads and the search engine. The shop's pages and
 * download folder are this site's own and stay out; so do secrets, which an import leaves as this site has them.
 * Each section declares its secrets in SECRETS, with the settings that say where each goes or whose it is (a
 * file that changes one of those forgets the secret rather than send it there); a section that declares nothing
 * is neither exported nor imported. A key named as a secret that no section declares stays out as well.
 * Payment methods, carriers and tax rates are the shop's records, made on their screens; they are not settings
 * here.
 */
final readonly class OptionSettingsArchive implements SettingsArchive
{
    public const string FORMAT = 'orillacart-settings';
    /**
     * Each section's secrets: secret key => the keys that say where it goes or whose it is.
     *
     * @var array<string, array<string, list<string>>>
     */
    public const array SECRETS = [
        'shop' => [],
        'tax' => [],
        'nexus' => [],
        'import_schemes' => [],
        'emails' => [],
        'email_look' => [],
        'invoices' => [],
        'customers' => [],
        'newsletter' => [],
        'reviews' => [],
        'storefront' => [],
        'currencies' => [],
        'export_columns' => [],
        'downloads' => [],
        'search' => ['password' => ['host', 'username', 'index']],
    ];

    public function __construct(
        private PluginContext $context,
        private SettingsRepository $shop,
        private TaxSettingsRepository $tax,
        private EmailSettingsRepository $emails,
        private EmailLookRepository $emailLook,
        private InvoiceSettingsRepository $invoices,
        private CustomerSettingsRepository $customers,
        private NewsletterSettingsRepository $newsletter,
        private ReviewSettingsRepository $reviews,
        private StorefrontSettingsRepository $storefront,
        private CurrencySettingsRepository $currencies,
        private ExportChoices $exportColumns,
        private FileDelivery $downloads,
        private EngineSettingsRepository $search,
        private NexusThresholdsRepository $nexus,
        private ImportRegistrationsRepository $importSchemes,
        private EventDispatcherInterface $events,
        private Transactions $transactions,
        private ClockInterface $clock,
    ) {}

    public function export(): array
    {
        $settings = [];
        foreach ($this->sections() as $section => [$option]) {
            $value = get_option($option);
            if (\is_array($value)) {
                $settings[$section] = self::withoutSecrets(self::secretsOf($section), $value);
            }
        }

        return [
            'format' => self::FORMAT,
            'version' => $this->context->version,
            'exported_at' => $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format(DATE_ATOM),
            'site' => home_url(),
            'settings' => $settings,
        ];
    }

    /**
     * Checks the whole file before anything is kept (PLAN 1139): what needs nothing written first (a section the
     * shop has, a list, search where the shop has it, a download method it knows); then every other section is
     * written and read back in one transaction, a section the shop cannot use put back as it was in it, and what
     * changing the shop's settings sets off (weights converted to a new unit) runs in it too, so nothing is seen,
     * nor kept, until all of it was checked. The download method last, through FileDelivery::change(), which tests
     * it with the web server before it saves it, as the settings screen does, and outside the transaction, as the
     * test is a request to the site.
     */
    public function import(array $file, bool $administrator): array
    {
        if (($file['format'] ?? null) !== self::FORMAT || !\is_array($file['settings'] ?? null)) {
            return ['imported' => [], 'refused' => ['file' => 'This is not a file of the shop\'s settings.']];
        }
        $refused = [];
        $sections = $this->sections();
        /** @var array<string, array<array-key, mixed>> $taken the sections to write, as the file has them */
        $taken = [];
        $downloads = null;
        foreach ($file['settings'] as $section => $value) {
            if (!\is_string($section) || !isset($sections[$section])) {
                $refused[(string) $section] = 'The shop has no such settings.';
            } elseif (!\is_array($value)) {
                $refused[$section] = 'The settings are not a list.';
            } elseif ($section === 'search' && ($problem = $this->searchElsewhere($value, $administrator)) !== null) {
                $refused[$section] = $problem;
            } elseif ($section === 'downloads') {
                $downloads = self::delivery($value);
                if ($downloads === null) {
                    $refused[$section] = 'These are not values the shop can use: method.';
                }
            } else {
                $taken[$section] = $value;
            }
        }

        try {
            [$imported, $refusedInside] = $this->transactions->run(fn(): array => $this->written($taken, $sections));
        } catch (\Throwable $e) {
            // Rolled back: WordPress's cache of options still holds what was written.
            foreach (array_keys($taken) as $section) {
                wp_cache_delete($sections[$section][0], 'options');
            }
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');

            throw $e;
        }
        $refused += $refusedInside;

        if ($downloads !== null) {
            $check = $this->downloads->change($downloads);
            if ($check->works) {
                $imported[] = 'downloads';
            } else {
                $refused['downloads'] = $check->message;
            }
        }

        return ['imported' => $imported, 'refused' => $refused];
    }

    /**
     * Writes each section and reads it back; one the shop does not keep as written is put back as it was. Runs in
     * the import's transaction.
     *
     * @param array<string, array<array-key, mixed>>          $taken
     * @param array<string, array{string, \Closure(): mixed}> $sections
     *
     * @return array{list<string>, array<string, string>} the sections imported, and those refused with why
     */
    private function written(array $taken, array $sections): array
    {
        $imported = [];
        $refused = [];
        $previousShop = $this->shop->load();
        foreach ($taken as $section => $value) {
            [$option, $roundTrip] = $sections[$section];
            $before = get_option($option);
            if ($section === 'search') {
                // All a file changes of the search is which of the two the shop uses: its database, or the server it
                // has. Where that server is, whether whoever runs the server saved that address, whose index it is
                // and whether the index is built stay as saved, also where the file leaves them out (the defaults
                // would then stand in for them).
                $value = ['engine' => $value['engine'] ?? SearchEngine::Database->value] + (\is_array($before) ? $before : []);
            }
            update_option($option, self::keepingSecrets(self::secretsOf($section), $value, \is_array($before) ? $before : []), true);
            try {
                $roundTrip();
                $changed = self::changed(self::secretsOf($section), $value, get_option($option));
                $problem = $changed === [] ? null : 'These are not values the shop can use: ' . implode(', ', $changed) . '.';
            } catch (\Throwable $e) {
                $problem = $e->getMessage();
            }
            if ($problem === null) {
                $imported[] = $section;
            } else {
                $before === false ? delete_option($option) : update_option($option, $before, true);
                $refused[$section] = $problem;
            }
        }
        // What changing the shop's settings sets off follows an import as it follows the settings screen, in the
        // same transaction: a conversion that fails takes the import with it.
        $now = $this->shop->load();
        if (!$now->equals($previousShop)) {
            $this->events->dispatch(new SettingsChanged($previousShop, $now));
        }

        return [$imported, $refused];
    }

    /**
     * The file's download method, as the shop knows them; null for one it does not.
     *
     * @param array<array-key, mixed> $value
     */
    private static function delivery(array $value): ?DeliverySettings
    {
        $method = DeliveryMethod::tryFrom(\is_string($value['method'] ?? null) ? $value['method'] : DeliveryMethod::Php->value);
        if ($method === null || (isset($value['prefix']) && !\is_string($value['prefix']))) {
            return null;
        }

        return \is_string($value['prefix'] ?? null) ? new DeliverySettings($method, $value['prefix']) : new DeliverySettings($method);
    }

    /**
     * Why the file's search settings are not taken: they name another OpenSearch server, user or index than the
     * shop uses now. The Search screen is where those are set: it asks the server, makes the index and checks that
     * it is no other shop's, and the password is never in a file anyway. A file switches the shop between its
     * database and the server it already has, which only the site's administrator switches on.
     *
     * @param array<array-key, mixed> $value
     */
    private function searchElsewhere(array $value, bool $administrator): ?string
    {
        $current = $this->search->load();
        $engine = $value['engine'] ?? SearchEngine::Database->value;
        if (!$administrator && $engine === SearchEngine::OpenSearch->value && $current->engine !== SearchEngine::OpenSearch) {
            return 'Only the site\'s administrator points the shop at an OpenSearch server.';
        }
        $same = self::address($value['host'] ?? $current->host) === self::address($current->host)
            && ($value['username'] ?? $current->username) === $current->username
            && ($value['index'] ?? $current->index) === $current->index;
        if ($same) {
            return null;
        }

        return $administrator
            ? 'The file names another OpenSearch server, user or index than this shop uses. Set them on the Search screen, which tests the server.'
            : 'Only the site\'s administrator points the shop at an OpenSearch server.';
    }

    /**
     * Each section's option, and how the shop reads it and saves it back: a valid file comes back as it was, so
     * what comes back otherwise was not one the shop can use.
     *
     * @return array<string, array{string, \Closure(): mixed}>
     */
    private function sections(): array
    {
        return [
            'shop' => [OptionSettingsRepository::OPTION, fn() => $this->shop->save($this->shop->load())],
            'tax' => [OptionTaxSettingsRepository::OPTION, fn() => $this->tax->save($this->tax->load())],
            'nexus' => [OptionNexusThresholdsRepository::OPTION, fn() => $this->nexus->save($this->nexus->load())],
            'import_schemes' => [OptionImportRegistrationsRepository::OPTION, fn() => $this->importSchemes->save($this->importSchemes->load())],
            'emails' => [OptionEmailSettingsRepository::OPTION, fn() => $this->emails->save($this->emails->load())],
            'email_look' => [OptionEmailLookRepository::OPTION, fn() => $this->emailLook->save($this->emailLook->load())],
            'invoices' => [OptionInvoiceSettingsRepository::OPTION, fn() => $this->invoices->save($this->invoices->load())],
            'customers' => [OptionCustomerSettingsRepository::OPTION, fn() => $this->customers->save($this->customers->load())],
            'newsletter' => [OptionNewsletterSettingsRepository::OPTION, fn() => $this->newsletter->save($this->newsletter->load())],
            'reviews' => [OptionReviewSettingsRepository::OPTION, fn() => $this->reviews->save($this->reviews->load())],
            'storefront' => [OptionStorefrontSettingsRepository::OPTION, fn() => $this->storefront->save($this->storefront->load())],
            'currencies' => [OptionCurrencySettingsRepository::OPTION, fn() => $this->currencies->save($this->currencies->load())],
            'export_columns' => [OptionExportChoices::OPTION, function (): void {
                foreach (ExportKind::cases() as $kind) {
                    $columns = $this->exportColumns->chosen($kind);
                    if ($columns !== null) {
                        $this->exportColumns->choose($kind, $columns);
                    }
                }
            }],
            // Imported through FileDelivery::change(), which tests the method before it saves it (import()).
            'downloads' => [WebServerFileDelivery::OPTION, static fn(): null => null],
            'search' => [OptionEngineSettingsRepository::OPTION, fn() => $this->search->save($this->search->load())],
        ];
    }

    /**
     * The secrets a section declares; one that declares nothing is refused, so no section's secrets go out by
     * being left undeclared.
     *
     * @return array<string, list<string>>
     */
    private static function secretsOf(string $section): array
    {
        return self::SECRETS[$section] ?? throw new \LogicException(\sprintf('The settings section "%s" does not declare its secrets.', $section));
    }

    /**
     * The keys whose values the shop kept otherwise than written; keys it does not keep at all (left from an
     * older version) are passed over.
     *
     * @param array<string, list<string>> $secrets
     * @param array<array-key, mixed>     $written
     *
     * @return list<string>
     */
    private static function changed(array $secrets, array $written, mixed $kept): array
    {
        $kept = \is_array($kept) ? self::withoutSecrets($secrets, $kept) : [];
        $changed = [];
        foreach (self::withoutSecrets($secrets, $written) as $key => $value) {
            if (\array_key_exists($key, $kept) && $kept[$key] !== $value) {
                $changed[] = (string) $key;
            }
        }

        return $changed;
    }

    /**
     * A section's settings without its declared secrets, nor any key named as one.
     *
     * @param array<string, list<string>> $secrets
     * @param array<array-key, mixed>     $value
     *
     * @return array<array-key, mixed>
     */
    public static function withoutSecrets(array $secrets, array $value): array
    {
        foreach ($value as $key => $item) {
            if (isset($secrets[(string) $key]) || SecretKeys::named((string) $key)) {
                unset($value[$key]);
            } elseif (\is_array($item)) {
                $value[$key] = self::withoutSecrets([], $item);
            }
        }

        return $value;
    }

    private static function address(mixed $value): string
    {
        return \is_scalar($value) ? rtrim(mb_strtolower(trim((string) $value)), '/') : '';
    }

    /**
     * The file's settings, with this site's secrets where they were: a declared secret stays unless the file
     * changes a setting that says where it goes or whose it is; a key named as a secret stays as this site has it.
     *
     * @param array<string, list<string>> $secrets
     * @param array<array-key, mixed>     $value
     * @param array<array-key, mixed>     $current
     *
     * @return array<array-key, mixed>
     */
    public static function keepingSecrets(array $secrets, array $value, array $current): array
    {
        $value = self::withoutSecrets($secrets, $value);
        foreach ($secrets as $secret => $goesWith) {
            $moved = array_any($goesWith, static fn(string $key): bool => self::address($value[$key] ?? '') !== self::address($current[$key] ?? ''));
            if (!$moved && \array_key_exists($secret, $current)) {
                $value[$secret] = $current[$secret];
            }
        }
        foreach ($current as $key => $item) {
            if (!isset($secrets[(string) $key]) && SecretKeys::named((string) $key)) {
                $value[$key] = $item;
            } elseif (\is_array($item) && \is_array($value[$key] ?? null)) {
                $value[$key] = self::keepingSecrets([], $value[$key], $item);
            }
        }

        return $value;
    }
}
