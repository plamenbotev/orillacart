<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Platform\WordPress\Security\WordPressStaffRoles;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Shared\Security\Capability;
use Psr\Log\NullLogger;

/**
 * A shop manager runs the shop and edits content like an editor, but cannot touch users, plugins or settings.
 */
final class ShopManagerTest extends RestTestCase
{
    public function testAShopManagerRunsTheShopButNotTheSite(): void
    {
        self::assertSame('Shop manager', wp_roles()->get_names()[ShopCapabilities::SHOP_MANAGER] ?? null);
        $manager = $this->actAs(ShopCapabilities::SHOP_MANAGER);

        foreach (['/orders', '/customers', '/settings', '/stock-sheet', '/attribute-sets'] as $route) {
            self::assertSame(200, $this->request('GET', $route)->get_status(), $route);
        }
        $product = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Lamp', 'post_status' => 'publish']);
        self::assertIsInt($product);
        self::assertTrue(current_user_can('edit_post', $product), 'edits products');
        wp_delete_post($product, true);

        foreach (['edit_others_posts', 'publish_pages', 'upload_files', 'moderate_comments'] as $capability) {
            self::assertTrue(user_can($manager, $capability), $capability);
        }
        foreach (['edit_users', 'list_users', 'promote_users', 'manage_options', 'activate_plugins', 'edit_theme_options', 'unfiltered_html'] as $capability) {
            self::assertFalse(user_can($manager, $capability), $capability);
        }
    }

    public function testTheRoleIsMadeOfItsOwnListAndKeepsWhatTheOwnerMadeOfIt(): void
    {
        $capabilities = new ShopCapabilities(new OptionSettingsRepository(new NullLogger()));
        $was = get_role(ShopCapabilities::SHOP_MANAGER)?->capabilities;
        self::assertIsArray($was);
        $editor = get_role('editor');
        self::assertInstanceOf(\WP_Role::class, $editor);
        try {
            // A site widened its Editor role, for reasons of its own.
            $editor->add_cap('edit_users');
            remove_role(ShopCapabilities::SHOP_MANAGER);
            $capabilities->activate();
            $made = get_role(ShopCapabilities::SHOP_MANAGER);
            self::assertInstanceOf(\WP_Role::class, $made);
            self::assertFalse($made->has_cap('edit_users'), 'not a copy of what the Editor holds');
            self::assertFalse($made->has_cap('unfiltered_html'));
            self::assertTrue($made->has_cap('edit_others_pages') && $made->has_cap('upload_files') && $made->has_cap(Capability::MANAGE_SHOP));

            // The owner takes one thing from it, and another is added by hand: an upgrade changes neither.
            $made->remove_cap('moderate_comments');
            $made->add_cap('manage_options');
            $capabilities->upgrade('1.0.0');
            $after = get_role(ShopCapabilities::SHOP_MANAGER);
            self::assertInstanceOf(\WP_Role::class, $after);
            self::assertFalse($after->has_cap('moderate_comments'), 'what the owner took stays taken');
            // A key held to the role is given the shop's own list of it, whatever a role editor added since.
            $roles = new WordPressStaffRoles();
            $held = $roles->find(ShopCapabilities::SHOP_MANAGER)['capabilities'] ?? [];
            self::assertNotContains('manage_options', $held);
            self::assertContains(Capability::MANAGE_SHOP, $held);
            self::assertContains(Capability::REFUNDS, $held);
            self::assertContains('edit_pages', $held);
        } finally {
            $editor->remove_cap('edit_users');
            remove_role(ShopCapabilities::SHOP_MANAGER);
            add_role(ShopCapabilities::SHOP_MANAGER, 'Shop manager', $was);
        }
    }
}
