<?php

declare(strict_types=1);

// One of the requests AtOnce::together() sends at the same moment: a process of its own, WordPress loaded as the
// tests load it, the job on its standard input and the gate's name as its argument.

require dirname(__DIR__) . '/bootstrap.php';

exit(OrillaCart\Tests\Integration\AtOnce::serve(is_string($argv[1] ?? null) ? $argv[1] : '', (string) stream_get_contents(STDIN)));
