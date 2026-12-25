<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\FailureMailSetting;

/** The choice in an option; until the owner chooses, the shop writes. */
final readonly class OptionFailureMail implements FailureMailSetting
{
    public const string OPTION = 'orillacart_extension_failure_mail';

    public function wanted(): bool
    {
        return get_option(self::OPTION) !== 'no';
    }

    public function want(bool $wanted): void
    {
        update_option(self::OPTION, $wanted ? 'yes' : 'no', false);
    }

    public function address(): string
    {
        return get_bloginfo('admin_email');
    }
}
