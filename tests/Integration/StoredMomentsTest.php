<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;

/**
 * Every moment is stored in UTC (PLAN 1143). Doctrine's own type wrote a moment's wall-clock time and dropped its
 * zone, so a gift card the shop (in Sofia) said runs out on 24 December ran out two hours late, and a sale's start
 * imported or sent with its offset began late by the offset.
 */
final class StoredMomentsTest extends RestTestCase
{
    public function testAMomentWithTheShopsOffsetIsStoredInUtc(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $this->actAs('administrator');
        // As the admin screen sends it: midnight in Sofia, with its offset.
        $made = $this->data($this->request('POST', '/gift-cards', ['amount' => '20', 'expires_at' => '2030-12-24T00:00:00+02:00'], nonce: true));
        $card = $made['card'] ?? null;
        self::assertIsArray($card);
        self::assertIsInt($card['id'] ?? null);
        try {
            $stored = $wpdb->get_var((string) $wpdb->prepare('SELECT expires_at FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_gift_cards', $card['id']));
            self::assertSame('Europe/Sofia', wp_timezone_string(), 'the tests\' shop is in Sofia');
            self::assertSame('2030-12-23 22:00:00', $stored, 'midnight in Sofia, in UTC');

            $read = $this->data($this->request('GET', "/gift-cards/{$card['id']}"))['card'] ?? null;
            self::assertIsArray($read);
            self::assertSame('2030-12-23T22:00:00+00:00', $read['expires_at'] ?? null, 'read back as the same moment');
        } finally {
            $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE card_id = %d', $wpdb->prefix . 'orillacart_gift_card_entries', $card['id']));
            $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_gift_cards', $card['id']));
        }
    }

    public function testASalesStartSentWithItsOffsetIsStoredInUtc(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $this->actAs('administrator');
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Lamp', 'post_status' => 'publish']);
        self::assertIsInt($post);
        try {
            $saved = $this->request('PUT', "/products/{$post}", ['price' => '40', 'sale' => ['price' => '35', 'from' => '2030-12-24T00:00:00+02:00', 'until' => null]], nonce: true);
            self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));

            $stored = $wpdb->get_var((string) $wpdb->prepare('SELECT sale_from FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_products', $post));
            self::assertSame('2030-12-23 22:00:00', $stored, 'the moment, in UTC: written as 00:00 before, two hours late');
            $sale = $this->data($this->request('GET', "/products/{$post}"))['sale'] ?? null;
            self::assertIsArray($sale);
            self::assertSame('2030-12-23T22:00:00+00:00', $sale['from'] ?? null);
        } finally {
            wp_delete_post($post, true);
        }
    }
}
