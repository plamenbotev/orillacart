<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\Doctrine;

/** Thrown to undo a transaction of the shop's that is never to be kept: an extension's test (ObjectStore::isolated()). */
final class UndoneOnPurpose extends \RuntimeException {}
