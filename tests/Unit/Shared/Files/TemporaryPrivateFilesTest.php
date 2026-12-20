<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Files;

use OrillaCart\Shared\Files\PrivateFiles;
use OrillaCart\Tests\Fixtures\Shared\PrivateFilesContract;
use OrillaCart\Tests\Fixtures\TemporaryPrivateFiles;

/** The tests' private files, to the same contract as the server's folder (LocalPrivateFilesTest). */
final class TemporaryPrivateFilesTest extends PrivateFilesContract
{
    protected function privateFiles(): PrivateFiles
    {
        return new TemporaryPrivateFiles();
    }
}
