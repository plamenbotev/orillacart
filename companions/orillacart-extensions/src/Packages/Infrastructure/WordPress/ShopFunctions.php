<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCart\Extension\Customer\CustomerGroup;
use OrillaCart\Extension\Order\OrderQuery;
use OrillaCart\Extension\Privacy\ReservedAddress;
use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedOwnEmail;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;
use OrillaCartExtensions\Packages\Application\Host\MadeInTheTest;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\ScriptFailure;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * `shop.orders` and `shop.products` as the add-on API lets add-ons reach them: an order by number, and the marks
 * the lists filter by; products and customers read, email sent, orders placed (design 61); products, variations,
 * attribute sets and categories made and changed (design 69). The registry is reached
 * lazily: it is what registers the scripted extensions.
 */
final readonly class ShopFunctions implements HostNamespace
{
    /** The most a search gives at once. */
    private const int MOST_FOUND = 100;


    public function __construct(
        #[AutowireServiceClosure(Registry::class)]
        private \Closure $registry,
        private HourlyQuota $quota,
        #[AutowireServiceClosure(PackageService::class)]
        private \Closure $packages,
        private ClockInterface $clock,
        private ExtensionMarkup $markup,
        private FilesUnderTest $tested,
        private MadeInTheTest $inTests,
    ) {}

    /** @param array<mixed> $order */
    private function orderRequest(array $order): \OrillaCart\Extension\Order\NewOrderRequest
    {
        foreach (\is_array($order['items'] ?? null) ? $order['items'] : [] as $item) {
            if (\is_array($item)) {
                $this->priced($item, 'unit_price');
            }
        }

        return Values::orderRequest($order);
    }

    /**
     * A price a script writes is in the shop's currency: money in another is refused, not taken as that many of
     * the shop's (money("5", "USD") is not five euros).
     *
     * @param array<mixed> $map
     *
     * @return array<mixed> the map, as it was given
     */
    private function priced(array $map, string ...$keys): array
    {
        foreach ($keys as $key) {
            $price = $map[$key] ?? null;
            $own = $price instanceof Money ? Ops::currencyOf($price) : null;
            $shop = $own === null ? null : $this->registry()->shop()->currency();
            if ($own !== $shop) {
                throw new ScriptError(\sprintf('The %s is in %s, and the shop prices in %s: convert it first.', str_replace('_', ' ', $key), $own, $shop));
            }
        }

        return $map;
    }

    public function functions(): array
    {
        return $this->inTests->saying([
            new HostFunction('shop.orders.search', function (Context $c, mixed $query = null): array {
                $query = $query === null ? [] : self::map($query, 'shop.orders.search');
                Values::only($query, ['status', 'text', 'customer_id', 'placed_from', 'placed_before', 'paid', 'test', 'limit', 'before'], 'shop.orders.search');
                $limit = isset($query['limit']) ? Ops::integer($query['limit']) : 20;
                try {
                    $orders = $this->registry()->orders()->search(new OrderQuery(
                        statuses: array_map(Values::text(...), \is_array($query['status'] ?? null) ? array_values($query['status']) : (isset($query['status']) ? [$query['status']] : [])),
                        text: Values::optionalText($query['text'] ?? null),
                        customerId: isset($query['customer_id']) ? self::id($query['customer_id']) : null,
                        placedFrom: isset($query['placed_from']) ? $this->moment($c, $query['placed_from']) : null,
                        placedBefore: isset($query['placed_before']) ? $this->moment($c, $query['placed_before']) : null,
                        paid: Values::optionalText($query['paid'] ?? null),
                        test: \array_key_exists('test', $query) ? ($query['test'] === null ? null : Ops::flag($query['test'], 'test')) : false,
                        limit: $limit,
                        before: isset($query['before']) ? Ops::integer($query['before']) : null,
                    ));
                } catch (\InvalidArgumentException $e) {
                    throw new ScriptError($e->getMessage());
                }
                // Each order is read with its lines, notes and adjustments: a query counted for every five.
                $this->inTests->read($c, \count($orders));
                $last = $orders === [] ? null : $orders[\count($orders) - 1]->number;

                return $c->measured(['orders' => array_map(Values::order(...), $orders), 'next' => \count($orders) >= max(1, min(OrderQuery::MOST, $limit)) ? $last : null]);
            }, 0, 1, 'shop.orders.search({ status, text, customer_id, placed_from, placed_before, paid, test, limit, before }): the orders found, newest first: { orders, next }; status one or a list (processing, completed…), text a number or part of an email, name, address or SKU, paid unpaid|paid|partly_refunded|refunded, test true for test orders only (false, none of them, when not said); limit 20, at most 100; give `before: next` for the next page; a query more for every five found', 'orders:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.orders.find', fn(Context $c, mixed $number): ?array => ($order = $this->registry()->orders()->find(Ops::integer($number))) === null ? null : Values::order($order), 1, 1, 'shop.orders.find(number): the order, or null', 'orders:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.orders.mark', fn(Context $c, mixed $number, mixed $mark): bool => $this->mark($c, 'order_filter', $mark, fn() => $this->registry()->orders()->mark(Ops::integer($number), Values::text($mark))), 2, 2, 'shop.orders.mark(number, filter_id): puts the order under the extension\'s order filter; false when there is no such order', 'orders:write', HostFunction::QUERY, writes: true),
            new HostFunction('shop.orders.unmark', function (Context $c, mixed $number, mixed $mark): null {
                $this->mark($c, 'order_filter', $mark, function () use ($number, $mark): bool {
                    $this->registry()->orders()->unmark(Ops::integer($number), Values::text($mark));

                    return true;
                });

                return null;
            }, 2, 2, 'shop.orders.unmark(number, filter_id): takes the order out of the filter', 'orders:write', HostFunction::QUERY, writes: true),
            new HostFunction('shop.orders.is_marked', fn(Context $c, mixed $number, mixed $mark): bool => $this->mark($c, 'order_filter', $mark, fn() => $this->registry()->orders()->isMarked(Ops::integer($number), Values::text($mark))), 2, 2, 'shop.orders.is_marked(number, filter_id): whether the order is under the filter', 'orders:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.products.mark', fn(Context $c, mixed $productId, mixed $mark): bool => $this->mark($c, 'product_filter', $mark, fn() => $this->registry()->products()->mark(Ops::integer($productId), Values::text($mark))), 2, 2, 'shop.products.mark(product_id, filter_id): puts the product under the extension\'s product filter', 'products:write', HostFunction::QUERY, writes: true),
            new HostFunction('shop.products.unmark', function (Context $c, mixed $productId, mixed $mark): null {
                $this->mark($c, 'product_filter', $mark, function () use ($productId, $mark): bool {
                    $this->registry()->products()->unmark(Ops::integer($productId), Values::text($mark));

                    return true;
                });

                return null;
            }, 2, 2, 'shop.products.unmark(product_id, filter_id): takes the product out of the filter', 'products:write', HostFunction::QUERY, writes: true),
            new HostFunction('shop.products.find', fn(Context $c, mixed $productId): ?array => ($product = $this->registry()->products()->find(Ops::integer($productId))) === null ? null : Values::product($product), 1, 1, 'shop.products.find(product_id): the product as shoppers see it now ({ id, name, type, sku, price, regular_price, for_sale, available, on_backorder, variations[{ id, label, sku, price, regular_price, for_sale, available, barcode, part_number }], published, attributes[{ id, name, options }], barcode, part_number, customs: { code, origin_country, description, no_barcode } }), or null', 'products:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.customers.find', fn(Context $c, mixed $customerId): ?array => ($customer = $this->registry()->customers()->find(Ops::integer($customerId))) === null ? null : Values::customer($customer), 1, 1, 'shop.customers.find(customer_id): the customer ({ id, email, first_name, last_name, registered_at, billing, shipping_address, group_ids, orders, addresses_from_order, test }), or null; where the account keeps no address, billing and shipping_address are their latest order\'s and addresses_from_order its number (else null)', 'customers:read', HostFunction::QUERY, writes: false),
            ...$this->customers(),
            ...$this->coupons(),
            // In a test nobody is subscribed: who is on the shop's newsletter is not for it to learn. It says otherwise in its shop map.
            new HostFunction('shop.newsletter.is_subscribed', fn(Context $c, mixed $email): bool => $this->registry()->newsletter()->isSubscribed(Values::text($email)), 1, 1, 'shop.newsletter.is_subscribed(email): whether the address is on the shop\'s newsletter now: signed up, confirmed where the shop asks for it, and not left. Ask right before each email that needs their consent. In a test nobody is, unless its shop map says so', 'newsletter:read', HostFunction::QUERY, static fn(Context $c, mixed $email): bool => false, writes: false),
            new HostFunction('shop.newsletter.find', fn(Context $c, mixed $id): ?array => ($subscription = $this->registry()->newsletter()->find(Ops::integer($id))) === null ? null : Values::subscription($subscription), 1, 1, 'shop.newsletter.find(id): the sign-up of an event\'s subscriber ({ id, email, first_name, last_name, customer_id, subscribed, signed_up_at }), or null once it was erased', 'newsletter:read', HostFunction::QUERY, static fn(Context $c, mixed $id): ?array => null, writes: false),
            new HostFunction('in_language', fn(Context $c, mixed $language, mixed $work): mixed => $this->inLanguage(Values::text($language), $work), 2, 2, 'in_language("de_DE", fn() { … }): what the function answers, its words (__ and the others) in that language, such as an order\'s for an email to its customer; words not translated into it stay as written', writes: false),
            new HostFunction('shop.email.send', fn(Context $c, mixed $to, mixed $subject, mixed $body, mixed $replyTo = null, mixed $language = null): bool => $this->emails($c, fn(): bool => $this->registry()->emails()->send(Values::text($to), Values::text($subject), $this->markup->of($c->grant->extension)->html(Values::text($body)), Values::optionalText($replyTo), Values::optionalText($language))), 3, 5, 'shop.email.send(to, subject, html, reply_to?, language?): an email in the shop\'s layout, from its address, in the reader\'s language ("de_DE", as an order\'s language) or the site\'s; write the subject and the body in it with in_language(); true when the mail system took it', 'email:send', HostFunction::EMAIL, fn(Context $c, mixed $to, mixed $subject, mixed $body, mixed $replyTo = null, mixed $language = null): bool => $this->wouldSend(Values::text($to), Values::text($subject), Values::text($body), Values::optionalText($replyTo), Values::optionalText($language)), writes: true),
            new HostFunction('shop.email.shop_address', fn(Context $c): string => $this->registry()->emails()->shopAddress(), 0, 0, 'shop.email.shop_address(): where the shop\'s own emails go, such as the one about a new order, for what the extension has to tell the owner. In a test it is shop@example.com, unless its shop map says otherwise', 'email:send', HostFunction::QUERY, static fn(Context $c): string => 'shop@example.com', writes: false),
            new HostFunction('shop.email.send_own', fn(Context $c, mixed $name, mixed $to, mixed $values = null, mixed $replyTo = null, mixed $language = null): bool => $this->emails($c, fn(): bool => $this->registry()->emails()->sendOwn($this->ownEmail($c, $name)->id(), Values::text($to), self::filled($values), Values::optionalText($replyTo), Values::optionalText($language))), 2, 5, 'shop.email.send_own(name, to, { value: text }, reply_to?, language?): the extension\'s email of that name (email "name" { … }) as the owner laid it out, with what its values say, as plain text, and where its places lead; one left out says nothing, and the text that names only it is left out; true when the mail system took it', 'email:send', HostFunction::EMAIL, function (Context $c, mixed $name, mixed $to, mixed $values = null, mixed $replyTo = null, mixed $language = null): bool {
                try {
                    $this->registry()->emails()->checkOwn($this->ownEmail($c, $name), Values::text($to), self::filled($values), Values::optionalText($replyTo), Values::optionalText($language));
                } catch (\InvalidArgumentException $e) {
                    throw new ScriptError($e->getMessage());
                }

                return true;
            }, writes: true),
            new HostFunction('shop.orders.create', fn(Context $c, mixed $order): array => Values::order($this->placed(fn() => $this->registry()->orderCreation()->create($this->request($c, \is_array($order) ? $order : [])))), 1, 1, 'shop.orders.create({ email, customer_id, billing, shipping_address, items: [{ product_id, quantity, option_ids, unit_price }], shipping_option, payment, paid, note, fields, email_customer, test }): places the order as the shop does by hand, and answers the order map; email_customer true sends the customer the shop\'s order email (needs email: send, counts as one of the run\'s emails), test true makes it a test order, never emailed, invoiced or counted; an order whose items all download or are services takes no shipping_option. In a test it is a test order, never emailed, and needs no permission in the test\'s body', 'orders:create', HostFunction::QUERY, $testOrder = fn(Context $c, mixed $order): array => Values::order($this->placed(fn() => $this->registry()->orderCreation()->create($this->orderRequest(['test' => true, 'email_customer' => false] + (\is_array($order) ? $order : []))))), writes: true, madeInTests: $testOrder),
            new HostFunction('shop.orders.quote', fn(Context $c, mixed $order): array => Values::orderQuote($this->placed(fn() => $this->registry()->orderCreation()->quote($this->orderRequest(self::map($order, 'shop.orders.quote'))))), 1, 1, 'shop.orders.quote({ …as shop.orders.create }): what the order would cost and how it could ship and be paid, nothing placed: { needs_shipping, shipping_options: [{ id, carrier, name, price, tax, total, to_pickup_point }], shipping_option, payments, subtotal, shipping, tax, total, currency }', 'orders:read', HostFunction::QUERY, writes: false),
            ...$this->catalog(),
            new HostFunction('shop.products.is_marked', fn(Context $c, mixed $productId, mixed $mark): bool => $this->mark($c, 'product_filter', $mark, fn() => $this->registry()->products()->isMarked(Ops::integer($productId), Values::text($mark))), 2, 2, 'shop.products.is_marked(product_id, filter_id): whether the product is under the filter', 'products:read', HostFunction::QUERY, writes: false),
        ]);
    }

    /**
     * The catalogue made and changed (design 69): products as drafts until published, their variations, attribute
     * sets and categories. In tests each works as it does, inside the test's rolled-back transaction, and is listed
     * in the result's effects.
     *
     * @return list<HostFunction>
     */
    private function catalog(): array
    {
        $writing = fn() => $this->registry()->productWriting();
        $create = fn(Context $c, mixed $product): array => Values::product($writing()->create(Values::productDraft($this->priced(self::map($product, 'shop.products.create'), 'price', 'sale_price'))));
        // In a test, what it made is the test's: it may go on to add variations to it and publish it, permission or not.
        $testCreate = static function (Context $c, mixed $product) use ($create): array {
            $made = $create($c, $product);
            $c->made('product', \is_int($made['id'] ?? null) ? $made['id'] : 0);

            return $made;
        };
        $own = static fn(\Closure $work, string $name): \Closure => static function (Context $c, mixed $id, mixed ...$rest) use ($work, $name): mixed {
            if (!$c->didMake('product', self::id($id))) {
                throw new ScriptError(\sprintf('In a test, %s works on a product the test made (shop.products.create), not on product %s.', $name, Values::text($id)));
            }

            return $work($c, $id, ...$rest);
        };
        $functions = [
            ['shop.products.create', $create, 1, 1, 'shop.products.create({ name, price, type, sku, sale_price, description, short_description, categories: ["A > B"], tags, stock, stockrooms: { id: level }, stock_mode: tracked|always_available|unavailable, weight, featured, attributes: [{ name, options, required }], attribute_set_ids, maker_id, responsible_id, safety_exemption, safety_warnings, barcode, part_number, no_barcode, customs_code, origin_country, customs_description }): makes a draft product, as an import row would, and answers the product map; shop.products.publish puts it on sale. In a test\'s body it needs no permission', 'products:write', $testCreate, true],
            ['shop.products.change', fn(Context $c, mixed $id, mixed $product): array => Values::product($writing()->change(self::id($id), Values::productDraft($this->priced(self::map($product, 'shop.products.change'), 'price', 'sale_price')))), 2, 2, 'shop.products.change(product_id, { …as create }): changes what the map gives; attributes replace the product\'s own, keeping the ids of those named alike', 'products:write', null, 'own'],
            ['shop.products.add_variation', fn(Context $c, mixed $id, mixed $variation): array => Values::variation($writing()->addVariation(self::id($id), Values::variationDraft($this->priced(self::map($variation, 'shop.products.add_variation'), 'price', 'sale_price')))), 2, 2, 'shop.products.add_variation(product_id, { options: { Colour: "Red" }, price, sku, sale_price, stock, barcode, part_number }): a variation of the options the product offers; price is the product\'s when left out. In a test\'s body it needs no permission for a product the test made', 'products:write', null, 'own'],
            ['shop.products.change_variation', fn(Context $c, mixed $id, mixed $variationId, mixed $variation): array => Values::variation($writing()->changeVariation(self::id($id), self::id($variationId), Values::variationDraft($this->priced(self::map($variation, 'shop.products.change_variation'), 'price', 'sale_price')))), 3, 3, 'shop.products.change_variation(product_id, variation_id, { price, sku, sale_price, stock, barcode, part_number })', 'products:write', null, 'own'],
            ['shop.products.publish', function (Context $c, mixed $id) use ($writing): null {
                $writing()->publish(self::id($id));

                return null;
            }, 1, 1, 'shop.products.publish(product_id): puts the product on sale; shoppers see it. In a test\'s body it needs no permission for a product the test made', 'products:publish', null, 'own'],
            ['shop.products.unpublish', function (Context $c, mixed $id) use ($writing): null {
                $writing()->unpublish(self::id($id));

                return null;
            }, 1, 1, 'shop.products.unpublish(product_id): takes it back to a draft', 'products:publish', null, 'own'],
            ['shop.products.trash', function (Context $c, mixed $id) use ($writing): null {
                $writing()->trash(self::id($id));

                return null;
            }, 1, 1, 'shop.products.trash(product_id): moves it to the trash; placed orders keep it', 'products:publish', null, 'own'],
            ['shop.attributes.save_set', function (Context $c, mixed $set): array {
                $set = self::map($set, 'shop.attributes.save_set');
                Values::only($set, ['id', 'name', 'attributes', 'active'], 'An attribute set');
                $id = isset($set['id']) ? self::id($set['id']) : null;

                return Values::attributeSet($this->registry()->attributeSets()->save($id, Values::text($set['name'] ?? ''), Values::attributeDrafts($set['attributes'] ?? []), Ops::flag($set['active'] ?? true, 'active')));
            }, 1, 1, 'shop.attributes.save_set({ id, name, attributes: [{ name, options, required }], active }): makes an attribute set (no id) or replaces one\'s attributes, keeping the ids of those named alike', 'products:write', null, 'new'],
            ['shop.categories.ensure', fn(Context $c, mixed $path): int => $this->registry()->categories()->ensure(Values::text($path)), 1, 1, 'shop.categories.ensure("Lighting > Desk lamps"): the category\'s id, made with its parents where missing', 'products:write', null, true],
        ];
        $made = [];
        foreach ($functions as $function) {
            [$name, $callable, $least, $most, $summary, $needs, $inTests, $madeInTests] = $function;
            $refusing = fn(Context $c, mixed ...$arguments): mixed => $this->refusing(static fn(): mixed => $callable($c, ...$arguments));
            $testing = $inTests === null ? $refusing : fn(Context $c, mixed ...$arguments): mixed => $this->refusing(static fn(): mixed => $inTests($c, ...$arguments));
            $withoutPermission = match ($madeInTests) {
                true => $testing,
                'own' => $own($testing, $name),
                // Makes one of its own; the shop's are not the test's to replace.
                'new' => static function (Context $c, mixed $made, mixed ...$rest) use ($testing, $name): mixed {
                    if (\is_array($made) && isset($made['id']) && !$c->didMake(MadeInTheTest::ATTRIBUTE_SET, Ops::integer($made['id']))) {
                        throw new ScriptError(\sprintf('In a test, %s makes a new one: leave the id out.', $name));
                    }

                    return $testing($c, $made, ...$rest);
                },
            };
            $made[] = new HostFunction($name, $refusing, $least, $most, $summary, $needs, HostFunction::QUERY, $testing, writes: true, madeInTests: $withoutPermission);
        }
        $made[] = new HostFunction('shop.products.search', function (Context $c, mixed $query = null): array {
            $query = $query === null ? [] : self::map($query, 'shop.products.search');
            Values::only($query, ['sku', 'words', 'category_id', 'limit', 'page'], 'shop.products.search');
            [$limit, $page] = self::paged($query, 'shop.products.search');

            $found = $this->registry()->products()->found(
                Values::optionalText($query['sku'] ?? null),
                Values::optionalText($query['words'] ?? null),
                isset($query['category_id']) ? self::id($query['category_id']) : null,
                $limit,
                $page,
            );
            // Each product is read in queries of its own: a query counted for every five.
            $this->inTests->read($c, \count($found->products));

            return $c->measured(['products' => array_map(Values::product(...), $found->products), 'next' => self::next($found->more, $limit, $page)]);
        }, 0, 1, 'shop.products.search({ sku, words, category_id, limit, page }): products by SKU, name or category, drafts too, newest first: { products, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 found end; a page can hold fewer than the limit and not be the last); a query more for every five found', 'products:read', HostFunction::QUERY, writes: false);
        $made[] = new HostFunction('shop.attributes.sets', fn(Context $c, mixed $query = null): array => self::inParts(
            $c,
            $query,
            'shop.attributes.sets',
            'sets',
            fn(int $offset, int $limit): array => $this->registry()->attributeSets()->slice($offset, $limit),
            Values::attributeSet(...),
            // Each set is read with its attributes and their options: a query counted for every five.
            static fn(int $read): int => intdiv($read, 5),
        ), 0, 1, 'shop.attributes.sets({ limit, page }): the attribute sets by name, each { id, name, active, attributes: [{ id, name, required, options: [{ id, name }] }] }; with no map all of them as a list (a run without room for them all stops: read pages), else a page: { sets, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 end); a query more for every five sets', 'products:read', HostFunction::QUERY, writes: false);
        // What a shopper sees, as the shop lists it (design 74): no permission, as it gives a visitor nothing new.
        $made[] = new HostFunction('shop.catalog.list', fn(Context $c, mixed $query = null): array => $c->measured(Values::catalogPage($this->registry()->catalog()->list($this->catalogQuery($query)))), 0, 1, 'shop.catalog.list({ words, category_id, tag_id, brand_ids, filters: { key: [values] }, price_min, price_max, in_stock, featured, on_sale, sort, page, per_page, facets, cards }): a page of the products shoppers find, as the shop\'s own listing finds them, only what is on sale, in the shopper\'s language and currency, priced as shown to them: { products: [{ id, name, type ("physical" or "virtual"), url, image { url, alt, width, height } or null, price, regular_price, highest_price (each text for money(), or null), with_tax, for_sale, in_stock, on_backorder, featured }], total, page, pages, per_page, facets: [{ key, label, values: [{ value, label, count, chosen }] }] (with facets: true), price_range { low, high }, cards (the shop\'s cards as HTML, with cards: true), sorts }; per_page up to 24, sort relevance (with words), order, newest, name, price_asc or price_desc', null, HostFunction::QUERY, writes: false);
        $made[] = new HostFunction('shop.categories.list', fn(Context $c, mixed $query = null): array => self::inParts(
            $c,
            $query,
            'shop.categories.list',
            'categories',
            fn(int $offset, int $limit): array => $this->registry()->categories()->slice($offset, $limit),
            Values::category(...),
            static fn(int $read): int => 0,
            // All of them as they always came, by path; a page by id, so pages hold still while categories are added.
            self::byPath(...),
        ), 0, 1, 'shop.categories.list({ limit, page }): the product categories, each { id, name, parent_id, path, products }; with no map all of them as a list, by path (a run without room for them all stops: read pages), else a page of them, oldest first: { categories, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 end)', 'products:read', HostFunction::QUERY, writes: false);
        $made[] = new HostFunction('shop.brands.list', fn(Context $c, mixed $query = null): array => self::inParts(
            $c,
            $query,
            'shop.brands.list',
            'brands',
            fn(int $offset, int $limit): array => $this->registry()->brands()->slice($offset, $limit),
            Values::brand(...),
            static fn(int $read): int => 0,
            self::byPath(...),
        ), 0, 1, 'shop.brands.list({ limit, page }): the product brands, as shop.categories.list gives the categories: each { id, name, parent_id, path, products }, all of them as a list, or with a map a page: { brands, next }', 'products:read', HostFunction::QUERY, writes: false);
        $made[] = new HostFunction('shop.makers.list', fn(Context $c): array => $c->measured(array_map(Values::maker(...), $this->registry()->makers()->all())), 0, 0, 'shop.makers.list(): who makes the shop\'s products and who answers for them in the EU, by name, each { id, name, address, country, contact, responsible_id, in_eu }: the ids of a product\'s safety.maker_id and safety.responsible_id. The owner adds them under Products > Makers', 'products:read', HostFunction::QUERY, writes: false);

        return $made;
    }

    /**
     * @param list<array<string, mixed>> $all
     *
     * @return list<array<string, mixed>>
     */
    private static function byPath(array $all): array
    {
        usort($all, static fn(array $a, array $b): int => strcasecmp(Values::text($a['path']), Values::text($b['path'])));

        return $all;
    }

    private function catalogQuery(mixed $query): \OrillaCart\Extension\Catalog\CatalogQuery
    {
        try {
            return Values::catalogQuery($query === null ? [] : self::map($query, 'shop.catalog.list'));
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage());
        }
    }

    /**
     * Customers made (API 27) and found. One made in a test is a test customer (design 62), never emailed, inside
     * the test's rolled-back transaction, and needs no permission in the test's body; outside tests it is made
     * with `customers: create`, as the shop makes one by hand: no sign-up email, nobody told.
     *
     * @return list<HostFunction>
     */
    private function customers(): array
    {
        $create = fn(Context $c, mixed $customer): array => Values::customer($this->placed(fn() => $this->registry()->customers()->create(Values::newCustomer(self::map($customer, 'shop.customers.create')))));
        // Of an address nobody has: whether anybody else's has an account is not for a test to learn.
        $testCreate = static function (Context $c, mixed $customer) use ($create): array {
            $customer = self::map($customer, 'shop.customers.create');
            if (!ReservedAddress::is(Values::text($customer['email'] ?? ''))) {
                throw new ScriptError('In a test, a customer\'s email is of a domain kept for tests, such as tester@example.com or buyer@shop.test.');
            }

            return $create($c, ['test' => true] + $customer);
        };

        return [
            new HostFunction('shop.customers.create', $create, 1, 1, 'shop.customers.create({ email, first_name, last_name, billing, shipping_address, test }): makes the customer\'s account as the shop does by hand, no email sent, and answers the customer map; billing and shipping_address are optional addresses ({ first_name, last_name, street, city, postcode, country, state, phone }), saved as the ones checkout starts from. In a test it is a test customer and needs no permission in the test\'s body', 'customers:create', HostFunction::QUERY, $testCreate, writes: true, madeInTests: $testCreate),
            new HostFunction('shop.customers.groups', fn(Context $c): array => $c->measured(array_map(static fn(CustomerGroup $group): array => ['id' => $group->id, 'name' => $group->name], $this->registry()->customers()->groups())), 0, 0, 'shop.customers.groups(): the shop\'s customer groups by name, [{ id, name }]. A test has none, unless its shop map says so', 'customers:read', HostFunction::QUERY, static fn(Context $c): array => [], writes: false),
            new HostFunction('shop.customers.groups_pricing', fn(Context $c, mixed $customer, mixed $product): array => $this->registry()->customers()->groupsPricing(Ops::integer($customer), Ops::integer($product)), 2, 2, 'shop.customers.groups_pricing(customer_id, product_id): the ids of the customer\'s groups that have a price rule of their own for the product now; say so to the customer where your extension filled the group. A test has none, unless its shop map says so', 'customers:read', HostFunction::QUERY, static fn(Context $c, mixed $customer, mixed $product): array => [], writes: false),
            new HostFunction('shop.customers.fill_group', fn(Context $c, mixed $group, mixed $customers): null => $this->placed(function () use ($group, $customers): null {
                $this->registry()->customers()->fillGroup(Ops::integer($group), Values::customerIds($customers));

                return null;
            }), 2, 2, 'shop.customers.fill_group(group_id, customer_ids): the group has these customers and no others from now on, at most ' . Values::MOST_IN_GROUP . '; an empty list empties it, and an id that is no customer\'s is left out. In a test nothing changes', 'customers:group', HostFunction::QUERY, static function (Context $c, mixed $group, mixed $customers): null {
                Values::customerIds($customers);

                return null;
            }, writes: true),
            new HostFunction('shop.customers.join', fn(Context $c, mixed $customer, mixed $group): null => $this->placed(function () use ($customer, $group): null {
                $this->registry()->customers()->joinGroup(Ops::integer($customer), Ops::integer($group));

                return null;
            }), 2, 2, 'shop.customers.join(customer_id, group_id): puts the customer in the group, whose prices are theirs from now on; one who is in it stays. In a test nothing changes', 'customers:group', HostFunction::QUERY, static fn(Context $c, mixed $customer, mixed $group): null => null, writes: true),
            new HostFunction('shop.customers.leave', fn(Context $c, mixed $customer, mixed $group): null => $this->placed(function () use ($customer, $group): null {
                $this->registry()->customers()->leaveGroup(Ops::integer($customer), Ops::integer($group));

                return null;
            }), 2, 2, 'shop.customers.leave(customer_id, group_id): takes the customer out of the group; one who is not in it is left as they are. In a test nothing changes', 'customers:group', HostFunction::QUERY, static fn(Context $c, mixed $customer, mixed $group): null => null, writes: true),
            new HostFunction('shop.customers.search', function (Context $c, mixed $query = null): array {
                $query = $query === null ? [] : self::map($query, 'shop.customers.search');
                Values::only($query, ['email', 'words', 'limit', 'page'], 'shop.customers.search');
                [$limit, $page] = self::paged($query, 'shop.customers.search');

                $found = $this->registry()->customers()->found(
                    Values::optionalText($query['email'] ?? null),
                    Values::optionalText($query['words'] ?? null),
                    $limit,
                    $page,
                );
                // Each customer is read with their addresses and orders: a query counted for every five.
                $this->inTests->read($c, \count($found->customers));

                return $c->measured(['customers' => array_map(Values::customer(...), $found->customers), 'next' => self::next($found->more, $limit, $page)]);
            }, 0, 1, 'shop.customers.search({ email, words, limit, page }): the shop\'s customers with that email (the whole address, any case), or with the words in their email or name, newest first: { customers, next }; limit 20, at most 100; give `page: next` for the next page (next is null after the last, and where the first 10 000 found end; a page can hold fewer than the limit and not be the last); a query more for every five found', 'customers:read', HostFunction::QUERY, writes: false),
        ];
    }

    /** @return list<HostFunction> */
    private function coupons(): array
    {
        $create = fn(Context $c, mixed $coupon): array => $this->placed(function () use ($c, $coupon): array {
            $map = $this->priced(self::map($coupon, 'shop.coupons.create'), 'amount', 'min_subtotal');
            $made = $this->registry()->coupons()->create(Values::newCoupon($map, self::madeBy($c), isset($map['ends_at']) ? $this->moment($c, $map['ends_at']) : null));

            return ['id' => $made->id, 'code' => $made->code];
        });

        // Works in a test as in the shop: what it finds there are the coupons the test made, undone with it.
        $withdraw = fn(Context $c, mixed $id): bool => $this->registry()->coupons()->withdraw(self::madeBy($c), Ops::integer($id));

        return [
            new HostFunction('shop.coupons.create', function (Context $c, mixed $coupon) use ($create): array {
                $this->quota->take($c, HourlyQuota::COUPONS, 'coupons');

                return $create($c, $coupon);
            }, 1, 1, 'shop.coupons.create({ discount: percent|order_amount|item_amount|free_shipping, amount, prefix, description, ends_at, uses, min_subtotal, product_ids, category_ids, exclude_sale_items, combines, first_order_only, group_ids }): makes a coupon and answers { id, code }; the shop makes the code, one nobody can guess, after the prefix; it is for one order unless uses says how many (null: any number). 500 an hour', 'coupons:make', HostFunction::QUERY, $create, writes: true),
            new HostFunction('shop.coupons.withdraw', $withdraw, 1, 1, 'shop.coupons.withdraw(id): takes back a coupon the extension made, whose code no longer works; false for none of its own', 'coupons:make', HostFunction::QUERY, $withdraw, writes: true),
        ];
    }

    private static function madeBy(Context $c): string
    {
        return 'extension:' . $c->grant->extension;
    }

    /** A moment a query names, in the shop's timezone; "yesterday" and "-7 days" count from the run's now. */
    private function moment(Context $c, mixed $text): \DateTimeImmutable
    {
        return TimeFunctions::momentIn(Values::text($text), wp_timezone(), $c->now($this->clock->now())->setTimezone(wp_timezone()));
    }

    /** @return array<mixed> */
    private static function map(mixed $value, string $function): array
    {
        return \is_array($value) ? $value : throw new ScriptError(\sprintf('%s takes a map.', $function));
    }

    /**
     * How many a search gives and which page of them: limit 20 (1 to 100), page 1 on. Pages reach the first
     * 10 000 found: past them every page reads all before it, so the search is narrowed instead.
     *
     * @param array<array-key, mixed> $query
     *
     * @return array{int, int}
     */
    private static function paged(array $query, string $function): array
    {
        $limit = max(1, min(self::MOST_FOUND, isset($query['limit']) ? Ops::integer($query['limit']) : 20));
        $page = isset($query['page']) ? Ops::integer($query['page']) : 1;
        if ($page < 1) {
            throw new ScriptError(\sprintf('%s: page is 1 or more, not %d', $function, $page));
        }
        if ($page * $limit > HostRules::SEARCH_REACH) {
            throw new ScriptError(\sprintf('%s reaches the first %d found: narrow the search instead of asking for page %d', $function, HostRules::SEARCH_REACH, $page));
        }

        return [$limit, $page];
    }

    /**
     * A list of the shop's that a script reads whole or a page at a time (PLAN 1187). With a query map, the page it
     * names: { key: [...], next }. Without one, all of it as a list, as it always came, read from the shop a part of
     * 100 at a time: the run stops once what it read outgrows the run's room, before the next part is read, so a
     * shop of any size is never built whole first. The queries counted are those the whole list counted before.
     *
     * @template T of object
     *
     * @param \Closure(int, int): list<T>                                 $slice   the shop's part at an offset, at most so many
     * @param \Closure(T): array<string, mixed>                           $value   what the script is given of one
     * @param \Closure(int): int                                          $queries the queries more for reading so many
     * @param null|\Closure(list<array<string, mixed>>): list<array<string, mixed>> $order   the order the whole list comes in
     *
     * @return array<mixed>
     */
    private static function inParts(Context $c, mixed $query, string $function, string $key, \Closure $slice, \Closure $value, \Closure $queries, ?\Closure $order = null): array
    {
        if ($query !== null) {
            $query = self::map($query, $function);
            Values::only($query, ['limit', 'page'], $function);
            [$limit, $page] = self::paged($query, $function);
            // One more than the page tells whether another follows.
            $read = $slice(($page - 1) * $limit, $limit + 1);
            $c->queried($queries(\count($read)));

            return $c->measured([$key => array_map($value, \array_slice($read, 0, $limit)), 'next' => self::next(\count($read) > $limit, $limit, $page)]);
        }
        $all = [];
        $made = 0;
        $offset = 0;
        do {
            $part = $slice($offset, self::MOST_FOUND);
            $c->queried($queries(\count($part)));
            $values = array_map($value, $part);
            $made += Ops::sizeUpTo($values, $c->room() + 1);
            $c->makes($made);
            array_push($all, ...$values);
            $offset += self::MOST_FOUND;
        } while (\count($part) === self::MOST_FOUND);

        return $c->measured($order === null ? $all : $order($all));
    }

    /** The page to ask for next: none after the last, and none past what a search reaches, which it would refuse. */
    private static function next(bool $more, int $limit, int $page): ?int
    {
        return $more && ($page + 1) * $limit <= HostRules::SEARCH_REACH ? $page + 1 : null;
    }

    private static function id(mixed $value): int
    {
        $id = Ops::integer($value);

        return $id > 0 ? $id : throw new ScriptError(\sprintf('"%s" is not an id.', Values::text($value)));
    }

    /**
     * What the shop refuses is an answer to the script, which may say so to whoever asked.
     *
     * @param \Closure(): mixed $work
     */
    private function refusing(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (\InvalidArgumentException $e) {
            throw new ScriptFailure(ScriptFailure::REFUSED, $e->getMessage());
        }
    }

    private function registry(): Registry
    {
        $registry = ($this->registry)();
        \assert($registry instanceof Registry);

        return $registry;
    }

    private function inLanguage(string $language, mixed $work): mixed
    {
        // Asked first and apart: what the script's own function throws is not this one's refusal.
        $shop = $this->registry()->shop();
        try {
            $shop->inLanguage($language, static fn(): null => null);
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage());
        }

        return $shop->inLanguage($language, static fn(): mixed => Ops::invoke($work, []));
    }

    /** One of the emails the extension declares, the one under test included, which the shop need not have. */
    private function ownEmail(Context $c, mixed $name): ScriptedOwnEmail
    {
        $extension = $c->grant->extension;
        $manifest = $this->declared($extension);
        $name = Values::text($name);
        $declaration = array_find($manifest?->ofKind('email') ?? [], static fn(array $declaration): bool => $declaration['name'] === $name);
        if ($manifest === null || $declaration === null) {
            $name = mb_strimwidth($name, 0, 40, '…');
            throw new ScriptError(\sprintf('The extension declares no email "%s": add email "%s" { … }', $name, $name));
        }

        return new ScriptedOwnEmail($extension, $extension, $declaration, static fn(string $text): string => $text, static fn(): array => Grant::embedsIn($manifest->needs()));
    }

    /** @return array<string, string> */
    private static function filled(mixed $values): array
    {
        $filled = [];
        foreach ($values === null ? [] : self::map($values, 'shop.email.send_own') as $name => $value) {
            $filled[(string) $name] = Values::text($value);
        }

        return $filled;
    }

    /** In a test no email is sent, and one the shop would refuse is refused all the same. */
    private function wouldSend(string $to, string $subject, string $body, ?string $replyTo, ?string $language): bool
    {
        try {
            $this->registry()->emails()->check($to, $subject, $body, $replyTo, $language);
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage());
        }

        return true;
    }

    /**
     * @param \Closure(): bool $work
     */
    private function emails(Context $c, \Closure $work): bool
    {
        // Fifty an hour for the extension, whoever asks: a public route is not a way to send the shop's mail.
        $this->quota->take($c, HourlyQuota::EMAILS, 'emails');
        try {
            return $work();
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage());
        }
    }

    /**
     * What the script asked to place. One that emails the customer sends mail as shop.email.send does: it needs
     * `email:send`, counts against the run's emails and the extension's hour, and the address is the order's.
     *
     * @param array<array-key, mixed> $order
     */
    private function request(Context $c, array $order): \OrillaCart\Extension\Order\NewOrderRequest
    {
        $request = $this->orderRequest($order);
        if ($request->emailCustomer && !$request->test) {
            $c->mails('shop.orders.create');
            $this->quota->take($c, HourlyQuota::EMAILS, 'emails');
        }
        // Every order holds its stock, a test order too until it is removed: jobs by the thousand would otherwise
        // take all there is.
        $this->quota->take($c, HourlyQuota::ORDERS, 'orders');

        return $request;
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    private function placed(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (\InvalidArgumentException $e) {
            // What the shop refuses is an answer to the script, which may say so to whoever asked.
            throw new ScriptFailure(ScriptFailure::REFUSED, $e->getMessage());
        }
    }

    /** What the extension declares: the files its tests run over, else those that run. */
    private function declared(string $extension): ?PackageManifest
    {
        $packages = ($this->packages)();
        \assert($packages instanceof PackageService);

        return $this->tested->manifest($extension) ?? $packages->runningManifest($extension);
    }

    /**
     * Marks of one of the extension's own filters: another extension's or an add-on's filter is theirs to fill.
     *
     * @param \Closure(): bool $work
     */
    private function mark(Context $c, string $kind, mixed $filter, \Closure $work): bool
    {
        $id = Values::text($filter);
        $own = $this->declared($c->grant->extension)?->ofKind($kind) ?? [];
        if (!\in_array($id, array_column($own, 'name'), true)) {
            // Named short: a script's text may be megabytes, and a name is not.
            $id = mb_strimwidth($id, 0, 40, '…');
            throw new ScriptError(\sprintf('"%s" is not one of the extension\'s filters: declare `%s "%s" { … }` to mark by it', $id, $kind, $id));
        }
        try {
            $done = $work();

            return \is_bool($done) && $done;
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage());
        }
    }
}
