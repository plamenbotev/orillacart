<?php

declare(strict_types=1);

return [
    'name' => 'example',
    'module' => 'CompanionExample\ExampleModule',
    'core' => '2.0',
    'autoload' => ['CompanionExample\\' => 'src/'],
    'migrations' => 'CompanionExample\Migrations',
    'textDomain' => 'orillacart-example',
];
