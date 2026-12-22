<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

/** Thrown to undo the transaction an extension's test ran in (RolledBackTests). */
final class TestDone extends \RuntimeException {}
