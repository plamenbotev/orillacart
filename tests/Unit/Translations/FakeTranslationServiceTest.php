<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Translations;

use OrillaCart\Tests\Fixtures\I18n\FakeTranslationService;
use OrillaCart\Tests\Fixtures\I18n\TranslationServiceContract;
use OrillaCart\Translations\Application\TranslationService;

/** The tests' translation service, to the same contract as WPML's (WpmlStringPackagesContractTest). */
final class FakeTranslationServiceTest extends TranslationServiceContract
{
    protected function service(): TranslationService
    {
        $service = new FakeTranslationService();
        $service->active = true;

        return $service;
    }
}
