<?php

/*
 * Fills a site with a large shop to measure (PLAN 738): products in categories and brands with sizes and colours,
 * and orders of them placed through the shop's own checkout by many guests. Only for the site bin/load-test
 * makes; it removes nothing, so never run it on a site you keep.
 *
 * One run makes a batch, as bin/load-test calls it: a process that made everything would only measure itself
 * growing. LOAD_PRODUCTS is how many the shop should have after the run, LOAD_ORDERS how many to place in it,
 * LOAD_BUYERS how many guests they are spread over. LOAD_VARIED is how many products with variations (four sizes in
 * three colours, each a variation with a price and stock of its own) the shop should have besides: the orders are
 * of the others.
 *
 *   LOAD_PRODUCTS=500 LOAD_ORDERS=0 wp eval-file bin/load-shop.php
 */

use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductBrandTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Shared\Persistence\LoadedEntities;

$wanted = ['products' => max(1, (int) (getenv('LOAD_PRODUCTS') ?: 500)), 'orders' => max(0, (int) getenv('LOAD_ORDERS'))];
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
$admin = (int) ($admins[0] ?? 1);
wp_set_current_user($admin);
// No mail leaves a load test.
add_filter('pre_wp_mail', '__return_true');
wp_suspend_cache_addition(true);

/**
 * Calls the plugin's REST API as whoever is signed in, failing loudly.
 *
 * @param array<string, mixed> $body
 */
function load_api(string $method, string $route, array $body = []): WP_REST_Response
{
    $request = new WP_REST_Request($method, '/orillacart/v1' . $route);
    $request->set_header('X-WP-Nonce', wp_create_nonce(\OrillaCart\Platform\WordPress\Security\WordPressCsrfProtection::action('wp_rest')));
    if ($body !== []) {
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode($body));
    }
    $response = rest_do_request($request);
    if ($response->get_status() >= 300) {
        WP_CLI::error(sprintf('%s %s answered %d: %s', $method, $route, $response->get_status(), wp_json_encode($response->get_data())));
    }

    return $response;
}

/** @return int the term's id, made when missing */
function load_term(string $name, string $taxonomy, int $parent = 0): int
{
    $found = term_exists($name, $taxonomy, $parent);
    $made = is_array($found) ? $found : wp_insert_term($name, $taxonomy, ['parent' => $parent]);
    if ($made instanceof WP_Error) {
        WP_CLI::error($made->get_error_message());
    }

    return (int) $made['term_id'];
}

/**
 * Forgets what making one product or order left loaded, as a new request would: the entities Doctrine holds and
 * what WordPress keeps of this process's posts, terms and queries. A run that kept them grew by 60 KB a product
 * with variations and ran out of memory after about 1 700 of them (PLAN 1181); it now stays the same size.
 */
function load_forget(): void
{
    $loaded = Plugin::booted()?->container()->get(LoadedEntities::class);
    if ($loaded instanceof LoadedEntities) {
        $loaded->forget();
    }
    wp_cache_flush_runtime();
    // Doctrine's entities forgotten hold one another: freed now, not when PHP's collector next gets round to it.
    gc_collect_cycles();
}

mt_srand(738 + (int) (getenv('LOAD_BATCH') ?: 0));
$batch = (int) (getenv('LOAD_BATCH') ?: 0);
$buyers = max(1, (int) (getenv('LOAD_BUYERS') ?: 500));
$categories = [];
foreach (['Clothing' => ['T-shirts', 'Hoodies', 'Jackets', 'Trousers', 'Socks'], 'Home' => ['Lamps', 'Mugs', 'Rugs', 'Chairs', 'Shelves'], 'Garden' => ['Pots', 'Tools', 'Seeds', 'Benches', 'Hoses'], 'Sport' => ['Balls', 'Bottles', 'Mats', 'Weights', 'Bags'], 'Office' => ['Pens', 'Notebooks', 'Desks', 'Folders', 'Clocks']] as $parent => $children) {
    $above = load_term($parent, ProductCategoryTaxonomy::NAME);
    foreach ($children as $child) {
        $categories[$child] = load_term($child, ProductCategoryTaxonomy::NAME, $above);
    }
}
$brands = array_map(static fn(string $brand): int => load_term($brand, ProductBrandTaxonomy::NAME), ['Nordwind', 'Kraft', 'Lumen', 'Alder', 'Birch', 'Cedar', 'Dune', 'Ember', 'Fjord', 'Grove', 'Harbor', 'Isle', 'Juniper', 'Kite', 'Larch', 'Moss', 'North', 'Oak', 'Pine', 'Quill']);
$known = array_column(array_filter(load_api('GET', '/search-filters')->get_data(), is_array(...)), 'key');
foreach (['Size' => 'size', 'Colour' => 'colour'] as $label => $key) {
    if (!in_array($key, $known, true)) {
        load_api('POST', '/search-filters', ['label' => $label, 'key' => $key, 'attributes' => [$label]]);
    }
}
load_api('PUT', '/payment-methods/cash_on_delivery', ['name' => 'Cash on delivery', 'active' => true, 'countries' => ['BG']]);

$adjectives = ['Classic', 'Modern', 'Soft', 'Heavy', 'Light', 'Bright', 'Quiet', 'Sturdy', 'Slim', 'Wide', 'Warm', 'Cool', 'Plain', 'Striped', 'Rustic', 'Compact'];
$colours = ['Black', 'White', 'Red', 'Blue', 'Green', 'Yellow', 'Grey', 'Brown'];
$names = array_keys($categories);
// What an earlier run on a kept site made is counted in.
// By their titles: a run cut off may have made some it did not yet note.
$varied = array_map(intval(...), get_posts(['post_type' => ProductPostType::NAME, 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids', 's' => 'in sizes', 'search_columns' => ['post_title']]));
$products = array_map(intval(...), get_posts(['post_type' => ProductPostType::NAME, 'post_status' => 'publish', 'numberposts' => $wanted['products'], 'fields' => 'ids', 'post__not_in' => $varied]));
$had = count($products);
$started = microtime(true);
for ($i = $had + 1; $i <= $wanted['products']; ++$i) {
    $kind = $names[mt_rand(0, count($names) - 1)];
    $colour = $colours[mt_rand(0, 7)];
    $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => $adjectives[mt_rand(0, 15)] . ' ' . strtolower($colour) . ' ' . rtrim(strtolower($kind), 's') . ' ' . $i, 'post_status' => 'publish', 'post_excerpt' => 'Made to last, number ' . $i . ' of the range.']);
    if (!is_int($id) || $id === 0) {
        WP_CLI::error('The product could not be made.');
    }
    load_api('PUT', "/products/{$id}", ['price' => number_format(mt_rand(300, 20000) / 100, 2, '.', ''), 'type' => 'virtual', 'stock_mode' => 'always_available', 'sku' => 'LOAD-' . $i, 'attributes' => [
        ['name' => 'Size', 'options' => array_map(static fn(string $size): array => ['name' => $size], array_slice(['S', 'M', 'L', 'XL'], mt_rand(0, 1), mt_rand(1, 3)))],
        ['name' => 'Colour', 'options' => [['name' => $colour]]],
    ]]);
    wp_set_object_terms($id, [$categories[$kind]], ProductCategoryTaxonomy::NAME);
    wp_set_object_terms($id, [$brands[mt_rand(0, count($brands) - 1)]], ProductBrandTaxonomy::NAME);
    $products[] = $id;
    load_forget();
}

$making = microtime(true) - $started;
$made = max(0, $wanted['products'] - $had);

// Products with variations, as a shop of clothes has them: a filter then has to find the variant that is M and red.
for ($i = count($varied) + 1; $i <= max(0, (int) getenv('LOAD_VARIED')); ++$i) {
    $kind = ['T-shirts', 'Hoodies', 'Jackets', 'Trousers', 'Socks'][mt_rand(0, 4)];
    $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => $adjectives[mt_rand(0, 15)] . ' ' . rtrim(strtolower($kind), 's') . ' in sizes ' . $i, 'post_status' => 'publish', 'post_excerpt' => 'In four sizes and three colours, number ' . $i . '.']);
    if (!is_int($id) || $id === 0) {
        WP_CLI::error('The product could not be made.');
    }
    $first = mt_rand(0, 7);
    $saved = load_api('PUT', "/products/{$id}", ['price' => '50.00', 'type' => 'virtual', 'stock_mode' => 'always_available', 'attributes' => [
        ['name' => 'Size', 'options' => array_map(static fn(string $size): array => ['name' => $size], ['S', 'M', 'L', 'XL'])],
        ['name' => 'Colour', 'options' => array_map(static fn(int $step): array => ['name' => $colours[($first + $step) % 8]], [0, 3, 5])],
        ['name' => 'Material', 'options' => [['name' => ['Cotton', 'Wool', 'Linen'][mt_rand(0, 2)]]]],
    ]])->get_data();
    $options = [];
    foreach (is_array($saved) && is_array($saved['offered'] ?? null) ? $saved['offered'] : [] as $attribute) {
        $options[$attribute['name']] = array_column($attribute['options'], 'id');
    }
    $base = mt_rand(1500, 9000);
    foreach ($options['Size'] ?? [] as $size) {
        foreach ($options['Colour'] ?? [] as $colour) {
            // One in eight is sold out.
            load_api('POST', "/products/{$id}/variations", ['option_ids' => [$size, $colour], 'sku' => "VAR-{$i}-{$size}-{$colour}", 'price' => number_format(($base + mt_rand(0, 800)) / 100, 2, '.', ''), 'stock_mode' => mt_rand(0, 7) === 0 ? 'unavailable' : 'always_available']);
        }
    }
    wp_set_object_terms($id, [$categories[$kind]], ProductCategoryTaxonomy::NAME);
    wp_set_object_terms($id, [$brands[mt_rand(0, count($brands) - 1)]], ProductBrandTaxonomy::NAME);
    $varied[] = $id;
    load_forget();
    if ($i % 50 === 0) {
        update_option('orillacart_load_varied', $varied, false);
    }
}
update_option('orillacart_load_varied', $varied, false);

// Orders, each a guest's from an address of their own, as the shop's checkout places them.
wp_set_current_user(0);
$started = microtime(true);
for ($i = 1; $i <= $wanted['orders']; ++$i) {
    $buyer = mt_rand(1, $buyers);
    $_SERVER['REMOTE_ADDR'] = '10.' . ($batch & 255) . '.' . ($i >> 8 & 255) . '.' . ($i & 255);
    unset($_COOKIE[CartCookie::NAME]);
    for ($line = mt_rand(1, 3); $line > 0; --$line) {
        $added = load_api('POST', '/cart/items', ['product_id' => $products[mt_rand(0, count($products) - 1)], 'quantity' => mt_rand(1, 2)]);
        $cookie = $added->get_headers()['Set-Cookie'] ?? '';
        if (is_string($cookie) && preg_match('/^' . CartCookie::NAME . '=([a-f0-9]{64});/', $cookie, $found) === 1) {
            $_COOKIE[CartCookie::NAME] = $found[1];
        }
    }
    load_api('POST', '/checkout', [
        'email' => "buyer{$buyer}@load.example",
        'billing' => ['first_name' => 'Buyer', 'last_name' => (string) $buyer, 'street' => $buyer . ' Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
        'payment' => 'cash_on_delivery',
    ]);
    load_forget();
}
$placing = microtime(true) - $started;
// The shop page, with the filters beside the products: the costliest listing a shopper asks for.
wp_set_current_user($admin);
$pages = get_option('orillacart_shop_pages');
$content = '<!-- wp:orillacart/product-filters /--><!-- wp:orillacart/products {"filters":false,"columns":3,"perPage":12} /-->';
if (is_array($pages) && is_int($pages['shop'] ?? null) && $pages['shop'] > 0) {
    wp_update_post(['ID' => $pages['shop'], 'post_content' => $content]);
    $shop = $pages['shop'];
} else {
    $shop = wp_insert_post(['post_type' => 'page', 'post_title' => 'Load shop', 'post_name' => 'load-shop', 'post_status' => 'publish', 'post_content' => $content]);
}
update_option('orillacart_load_shop', get_permalink((int) $shop));
WP_CLI::success(sprintf('%d products (%d made, %.0f a second) and %d with variations, %d orders placed (%.0f a second).', count($products), $made, $made / max(0.001, $making), count($varied), $wanted['orders'], $wanted['orders'] / max(0.001, $placing)));
