<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** The plugin the extensions come in, as WordPress has it: what the shop keeps for them is kept in its name. */
interface MainFile
{
    /** The full path of its main file. */
    public function file(): string;

    /** The address of one of the files it comes with. */
    public function address(string $path): string;
}
