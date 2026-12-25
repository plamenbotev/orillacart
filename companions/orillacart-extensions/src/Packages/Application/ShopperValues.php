<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** Whether extensions granted `browser: keep` keep small values in the shopper's browser (PLAN 1427). */
enum ShopperValues: string
{
    case Never = 'never';
    /** Once the visitor agreed to preferences in the site's cookie notice, as WordPress's Consent API tells it. */
    case Agreed = 'agreed';
    case Always = 'always';
}
