<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Background;

/**
 * Thrown by what runs in the background (a Job, a schedule, an event's handler): trying again cannot help, as when the
 * booking is gone. It fails at once, with this message for the shop to read, and is not tried again. Since version 42.
 */
final class GiveUp extends \RuntimeException {}
