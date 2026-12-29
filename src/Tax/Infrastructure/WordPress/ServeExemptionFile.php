<?php

declare(strict_types=1);

namespace OrillaCart\Tax\Infrastructure\WordPress;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\PrivateFile;
use OrillaCart\Tax\Application\ExemptionCertificates;

/**
 * The copy of a certificate a customer sent, for the shop manager from the customer's page:
 * admin-post.php?action=orillacart_exemption_file&customer=12&exemption=34 with the nonce the admin screens
 * hold for it. Always as an attachment, never shown in the browser, which runs nothing of it.
 */
#[AsHook('admin_post_orillacart_exemption_file', method: 'serve')]
final readonly class ServeExemptionFile
{
    public function __construct(private ExemptionCertificates $certificates) {}

    public function serve(): never
    {
        PrivateFile::send('orillacart_exemption_file', Capability::VIEW_CUSTOMERS, __('You may not see customers’ certificates.', 'orillacart'), 'customer', 'exemption', $this->certificates->file(...));
    }
}
