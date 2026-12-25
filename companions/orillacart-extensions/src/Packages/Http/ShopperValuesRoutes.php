<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Http;

use OrillaCart\Extension\Rest\Access;
use OrillaCart\Extension\Rest\Answer;
use OrillaCart\Extension\Rest\Request;
use OrillaCart\Extension\Rest\Route;
use OrillaCartExtensions\Packages\Application\ShopperValues;
use OrillaCartExtensions\Packages\Application\ShopperValuesSetting;

/** The owner's choice of what extensions keep in shoppers' browsers, on the Extensions screen. */
final readonly class ShopperValuesRoutes
{
    private const array CHOICE = [
        'type' => 'object',
        'properties' => ['keep' => ['description' => 'never; agreed: once the visitor agreed to preferences in the site\'s cookie notice; or always.', 'type' => 'string', 'enum' => ['never', 'agreed', 'always']]],
        'required' => ['keep'],
        'additionalProperties' => false,
    ];

    public function __construct(private ShopperValuesSetting $setting, private Answers $answers) {}

    /** What extensions may keep in shoppers' browsers. */
    #[Route('GET', '/extensions/shopper-values', Access::ViewExtensions)]
    public function show(): Answer
    {
        return $this->answers->ok(fn(): mixed => ['keep' => $this->setting->get()]);
    }

    /** Chooses what extensions may keep in shoppers' browsers. */
    #[Route('PUT', '/extensions/shopper-values', Access::Extensions)]
    public function save(Request $request): Answer
    {
        $choice = ShopperValues::from($this->answers->input($request, self::CHOICE)->text('keep'));

        return $this->answers->ok(function () use ($choice): mixed {
            $this->setting->set($choice);

            return ['keep' => $choice];
        });
    }
}
