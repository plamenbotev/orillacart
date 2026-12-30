<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Application\Adapters\MissedCartRule;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedAssistantTool;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedBlockPattern;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedCartRule;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedColumn;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedCourier;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedEmailPart;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedEvent;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedFieldCheck;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedFieldColumn;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedFilter;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedHomeContributor;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedMailingList;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedOrderAction;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedOrderAdjuster;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedOrderFee;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedOwnEmail;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedPaymentGateway;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedPriceAdjuster;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedProductBlock;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedProvider;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedRefundingGateway;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedShippingMethod;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedSiteBlock;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use Psr\Log\LoggerInterface;

/**
 * Registers what the enabled extensions declare on the add-on registry, as a PHP add-on would, through adapters
 * that run the scripts: payment gateways, shipping methods, cart rules, order fees, price and order adjusters,
 * checkout fields, order actions, columns, filters and searches, Home contributors, assistant tools, product
 * blocks, site blocks, block patterns and mailing lists; and the fields it declares on products and orders as columns of the exports. One
 * extension that cannot start does not keep the others out; where it checks orders, none is taken without it.
 */
final readonly class ScriptedRegistrant
{
    public function __construct(
        private PackageService $packages,
        private ScriptRunner $runner,
        private ExtensionMarkup $markup,
        private LoggerInterface $logger,
        private SiteWords $words,
        private ExtensionFields $fields,
        private ExtensionRecords $records,
        private ExtensionAssets $assets,
        private ExtensionFrames $frames,
        private ShownViews $views,
    ) {}

    public function register(Registry $registry): void
    {
        // First: an extension that fails while it registers is counted.
        ExtensionLimits::register($registry);
        $running = $this->packages->start();
        $missed = $running->missed;
        foreach ($running->loaded as $loaded) {
            try {
                // Its id is its own from here on: the plugins register after the extensions.
                $this->markup->of($loaded->slug);
                $held = ClaimedNames::heldInThe($registry, $loaded);
                if ($held !== []) {
                    throw new \RuntimeException(\sprintf('Another add-on of the shop has these names already: %s.', implode(', ', $held)));
                }
                // All made before the first is registered: an extension is taken whole or not at all.
                $providers = $this->providers($loaded);
                $columns = $this->columns($loaded);
                $emails = $this->emails($loaded);
                foreach ($providers as $provider) {
                    $this->put($registry, $provider);
                }
                foreach ($columns as [$owner, $column]) {
                    $owner === 'order' ? $registry->orderColumn($column) : $registry->productColumn($column);
                }
                foreach ($emails as $email) {
                    $registry->ownEmail($email);
                }
                foreach ($loaded->manifest->ofKind('event') as $declaration) {
                    $registry->event(new ScriptedEvent($loaded->slug, $declaration)->declared($loaded->word(...)));
                }
            } catch (\Throwable $e) {
                $this->logger->error('The extension "{extension}" could not register: {message}', ['extension' => $loaded->slug, 'message' => $e->getMessage(), 'exception' => $e]);
                $this->packages->couldNotStart($loaded->slug, $e->getMessage());
                if (OrderGuards::in($loaded->package->runningSource())) {
                    $missed[] = $loaded->slug;
                }
            }
        }
        foreach ($missed as $extension) {
            $registry->cartRule(new MissedCartRule($extension));
        }
    }

    /**
     * The providers an extension declares, as the contracts they answer: a gateway with `refund` refunds, a
     * shipping method with `create_shipment` books, a filter with `find` searches.
     *
     * @return list<ScriptedProvider>
     */
    public function providers(LoadedPackage $loaded): array
    {
        $providers = [];
        foreach ($loaded->manifest->all() as $declaration) {
            $provider = match ($declaration['kind']) {
                'payment_gateway' => ScriptRunner::has($declaration, 'refund') ? new ScriptedRefundingGateway($loaded, $declaration, $this->runner) : new ScriptedPaymentGateway($loaded, $declaration, $this->runner),
                'shipping_method' => ScriptRunner::has($declaration, 'create_shipment') ? new ScriptedCourier($loaded, $declaration, $this->runner) : new ScriptedShippingMethod($loaded, $declaration, $this->runner),
                'cart_rule' => new ScriptedCartRule($loaded, $declaration, $this->runner),
                'order_fee' => new ScriptedOrderFee($loaded, $declaration, $this->runner),
                'price_adjuster' => new ScriptedPriceAdjuster($loaded, $declaration, $this->runner),
                'order_adjuster' => new ScriptedOrderAdjuster($loaded, $declaration, $this->runner),
                'checkout_field' => new ScriptedFieldCheck($loaded, $declaration, $this->runner),
                'order_action' => new ScriptedOrderAction($loaded, $declaration, $this->runner),
                'order_column', 'product_column' => new ScriptedColumn($loaded, $declaration, $this->runner),
                'order_filter', 'product_filter' => new ScriptedFilter($loaded, $declaration, $this->runner),
                'home' => new ScriptedHomeContributor($loaded, $declaration, $this->runner, $this->words),
                'assistant_tool' => new ScriptedAssistantTool($loaded, $declaration, $this->runner),
                'product_block' => new ScriptedProductBlock($loaded, $declaration, $this->runner, $this->markup->of($loaded->slug), $this->views),
                'site_block' => new ScriptedSiteBlock($loaded, $declaration, $this->runner, $this->markup->of($loaded->slug), $this->assets, $this->frames, $this->views),
                'pattern' => new ScriptedBlockPattern($loaded, $declaration, $this->runner),
                'email_part' => new ScriptedEmailPart($loaded, $declaration, $this->runner, $this->assets),
                'mailing_list' => new ScriptedMailingList($loaded, $declaration, $this->runner),
                default => null,
            };
            if ($provider !== null) {
                $providers[] = $provider;
            }
        }

        return $providers;
    }

    /**
     * The extension's fields on products and orders as columns of the exports, but for those saying `column: false`.
     *
     * @return list<array{string, ScriptedFieldColumn}> the owner kind and the column
     */
    public function columns(LoadedPackage $loaded): array
    {
        $columns = [];
        foreach ([ShopRecord::Product, ShopRecord::Order] as $record) {
            foreach ($this->fields->of($loaded, $record) as $field) {
                if ($field->column()) {
                    $columns[] = [$record->value, new ScriptedFieldColumn($loaded, $record, $field, $this->records, $this->fields)];
                }
            }
        }

        return $columns;
    }

    /** @return list<ScriptedOwnEmail> the emails it sends, which the owner lays out */
    public function emails(LoadedPackage $loaded): array
    {
        return array_map(
            fn(array $declaration): ScriptedOwnEmail => new ScriptedOwnEmail($loaded->slug, $loaded->name, $declaration, $loaded->word(...), fn(): array => $this->assets->embeds($loaded->slug)),
            $loaded->manifest->ofKind('email'),
        );
    }

    private function put(Registry $registry, ScriptedProvider $provider): void
    {
        $kind = $provider->kind();
        match (true) {
            $provider instanceof ScriptedPaymentGateway => $registry->paymentGateway($provider),
            $provider instanceof ScriptedShippingMethod => $registry->shippingMethod($provider),
            $provider instanceof ScriptedCartRule => $registry->cartRule($provider),
            $provider instanceof ScriptedOrderFee => $registry->orderFee($provider),
            $provider instanceof ScriptedPriceAdjuster => $registry->priceAdjuster($provider),
            $provider instanceof ScriptedOrderAdjuster => $registry->orderAdjuster($provider),
            $provider instanceof ScriptedFieldCheck => $registry->checkoutField($provider->field()),
            $provider instanceof ScriptedOrderAction => $registry->orderAction($provider),
            $provider instanceof ScriptedColumn && $kind === 'order_column' => $registry->orderColumn($provider),
            $provider instanceof ScriptedColumn => $registry->productColumn($provider),
            $provider instanceof ScriptedFilter && $kind === 'order_filter' => $this->orderFilter($registry, $provider),
            $provider instanceof ScriptedFilter => $this->productFilter($registry, $provider),
            $provider instanceof ScriptedHomeContributor => $registry->homeContributor($provider),
            $provider instanceof ScriptedAssistantTool => $registry->assistantTool($provider),
            $provider instanceof ScriptedProductBlock => $registry->productBlock($provider),
            $provider instanceof ScriptedSiteBlock => $registry->siteBlock($provider),
            $provider instanceof ScriptedBlockPattern => $registry->blockPattern($provider),
            $provider instanceof ScriptedEmailPart => $registry->emailPart($provider),
            $provider instanceof ScriptedMailingList => $registry->mailingList($provider),
            default => throw new \LogicException(\sprintf('Nothing registers a "%s" with the shop.', $kind)),
        };
    }

    private function orderFilter(Registry $registry, ScriptedFilter $filter): void
    {
        $registry->orderFilter($filter);
        if ($filter->searches()) {
            $registry->orderSearch($filter);
        }
    }

    private function productFilter(Registry $registry, ScriptedFilter $filter): void
    {
        $registry->productFilter($filter);
        if ($filter->searches()) {
            $registry->productSearch($filter);
        }
    }
}
