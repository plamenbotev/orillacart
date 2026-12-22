<?php

declare(strict_types=1);

// What OrillaCart reads to load this companion (design 81): literals only. No text domain of its own yet: its
// words are still the core's (orillacart), in the core's translations.
return [
    'name' => 'extensions',
    'module' => 'OrillaCart\Platform\Companion\ExtensionsModule',
    'core' => '2.0',
    'autoload' => ['OrillaCart\\' => 'src/'],
    'migrations' => 'OrillaCart\Packages\Migrations',
];
