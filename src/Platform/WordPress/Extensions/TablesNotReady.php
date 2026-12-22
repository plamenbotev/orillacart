<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

/**
 * An add-on's tables are not as it needs them yet: it is left out of this request, all it adds with it. Whoever throws
 * it has said why where someone looks (AddOnTables), so the registry does not log it again.
 */
final class TablesNotReady extends \RuntimeException {}
