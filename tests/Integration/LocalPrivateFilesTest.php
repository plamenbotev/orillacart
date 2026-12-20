<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Files\LocalPrivateFiles;
use OrillaCart\Shared\Files\PrivateFiles;
use OrillaCart\Tests\Fixtures\Shared\PrivateFilesContract;

/** The private files in the site's folder, to the same contract as the tests' (TemporaryPrivateFilesTest). */
final class LocalPrivateFilesTest extends PrivateFilesContract
{
    protected function privateFiles(): PrivateFiles
    {
        return new LocalPrivateFiles();
    }
}
