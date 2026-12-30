<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Application\Site;

final class FakeSite implements Site
{
    public string $name = 'Lamp Shop';

    public function name(): string
    {
        return $this->name;
    }

    public function adminEmail(): string
    {
        return 'owner@shop.test';
    }

    public function url(): string
    {
        return 'https://shop.test/';
    }

    /** @var list<int> products that are gone */
    public array $gone = [];

    public function productUrl(int $productId): ?string
    {
        return \in_array($productId, $this->gone, true) ? null : "https://shop.test/?p={$productId}";
    }

    /** @var list<int> pictures of the media library */
    public array $pictures = [5];

    public function imageUrl(int $id): ?string
    {
        return \in_array($id, $this->pictures, true) ? "https://shop.test/pictures/{$id}.png" : null;
    }

    public function emailEditorUrl(string $name): string
    {
        return 'https://shop.example/wp-admin/admin.php?page=orillacart-emails&email=' . rawurlencode($name);
    }

    public function userEmail(int $userId): ?string
    {
        return $userId === 7 ? 'manager@shop.test' : null;
    }
}
