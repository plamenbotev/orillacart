<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/** An object was changed or deleted after the add-on read it: nothing of this change is saved. Since version 42. */
final class ChangedMeanwhile extends \RuntimeException {}
