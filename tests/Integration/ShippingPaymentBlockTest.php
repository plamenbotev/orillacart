<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

/** The page of the ways to ship says where each rate goes, state by state, and that it has limits when it has. */
final class ShippingPaymentBlockTest extends RestTestCase
{
    /** @var list<int> */
    private array $carriers = [];

    protected function tearDown(): void
    {
        foreach ($this->carriers as $carrier) {
            $this->request('DELETE', "/carriers/{$carrier}", nonce: true);
        }
        parent::tearDown();
    }

    public function testEachRateIsNamedWithItsPlacesAndLimits(): void
    {
        $this->actAs('administrator');
        $made = $this->request('POST', '/carriers', ['name' => 'Zz Post', 'rates' => [
            ['name' => 'Zz West', 'price' => '5', 'regions' => ['US-CA']],
            ['name' => 'Zz Mainland', 'price' => '6', 'regions' => ['US'], 'excluded_regions' => ['US-HI']],
            ['name' => 'Zz Town', 'price' => '7', 'regions' => ['BG'], 'postcodes' => ['1000']],
            ['name' => 'Zz Middle', 'price' => '8', 'subtotal' => ['min' => '10', 'max' => '50']],
        ]], nonce: true);
        self::assertSame(201, $made->get_status(), (string) wp_json_encode($made->get_data()));
        $id = $this->data($made)['id'];
        self::assertIsInt($id);
        $this->carriers[] = $id;

        $text = (string) preg_replace('/\s+/', ' ', wp_strip_all_tags(do_blocks('<!-- wp:orillacart/shipping-payment /-->')));

        self::assertStringContainsString('Zz West, United States (California):', $text);
        self::assertMatchesRegularExpression('/Zz Mainland, United States [^:]*\(except United States \(Hawaii\)\):/', $text);
        self::assertMatchesRegularExpression('/Zz Town, Bulgaria: [^;]*7[^;]*; it has further limits/', $text);
        self::assertMatchesRegularExpression('/Zz Middle, Everywhere: [^;]*for orders from [^,;]*10[^;]*for orders below [^;]*50/', $text);
        self::assertSame(1, substr_count($text, 'it has further limits'));
    }
}
