<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

/**
 * The site the shop runs on, as emails name it.
 */
interface Site
{
    public function name(): string;

    public function adminEmail(): string;

    public function url(): string;

    /** A product's page; null for one gone. */
    public function productUrl(int $productId): ?string;

    /** Where a picture of the media library is, no larger than an email needs it; null for one gone, or no picture. */
    public function imageUrl(int $id): ?string;

    /** Where the owner lays out the email of this name. */
    public function emailEditorUrl(string $name): string;

    /** The email of a WordPress user; null for one that does not exist. */
    public function userEmail(int $userId): ?string;
}
