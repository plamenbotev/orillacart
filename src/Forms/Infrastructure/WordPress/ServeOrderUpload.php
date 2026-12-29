<?php

declare(strict_types=1);

namespace OrillaCart\Forms\Infrastructure\WordPress;

use OrillaCart\Forms\Application\FormUploads;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\PrivateFile;

/**
 * A file a shopper sent with an item, for the shop manager from the order screen:
 * admin-post.php?action=orillacart_order_upload&order=12&upload=34 with the nonce the admin screens hold for it.
 * Only the order's own files; always as an attachment, never shown in the browser, which runs nothing of it.
 */
#[AsHook('admin_post_orillacart_order_upload', method: 'serve')]
final readonly class ServeOrderUpload
{
    public function __construct(private FormUploads $uploads) {}

    public function serve(): never
    {
        PrivateFile::send('orillacart_order_upload', Capability::MANAGE_SHOP, __('You may not see the files of orders.', 'orillacart'), 'order', 'upload', $this->uploads->file(...));
    }
}
