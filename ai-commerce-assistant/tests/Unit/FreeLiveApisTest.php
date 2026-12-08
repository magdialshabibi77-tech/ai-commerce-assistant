<?php

namespace Tests\Unit;

use App\Services\Currency\LiveCurrencyConverter;
use App\Services\ExternalSources\Connectors\DummyJsonCatalogConnector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FreeLiveApisTest extends TestCase
{
    public function test_live_currency_converter_fetches_and_caches_rates_when_enabled(): void
    {
        Cache::forget('live_currency_rates_usd_v1');

        Http::fake([
            'https://open.er-api.com/*' => Http::response([
                'result' => 'success',
                'rates' => [
                    'USD' => 1,
                    'SAR' => 3.76,
                    'AED' => 3.6725,
                ],
            ], 200),
        ]);

        $converter = new LiveCurrencyConverter(allowLiveInTests: true);

        $this->assertSame('376.0000', $converter->convert(100, 'USD', 'SAR'));
        $this->assertSame('3.760000', $converter->getRate('USD', 'SAR'));
    }

    public function test_live_currency_converter_falls_back_gracefully_on_http_failure(): void
    {
        Cache::forget('live_currency_rates_usd_v1');

        Http::fake([
            'https://open.er-api.com/*' => Http::response([], 503),
        ]);

        $converter = new LiveCurrencyConverter(allowLiveInTests: true);

        // Falls back to StaticCurrencyConverter (1 USD = 3.75 SAR)
        $this->assertSame('375.0000', $converter->convert(100, 'USD', 'SAR'));
    }

    public function test_dummyjson_connector_translates_arabic_queries_and_normalizes_products(): void
    {
        Cache::flush();

        Http::fake([
            'https://dummyjson.com/products/search*' => Http::response([
                'products' => [
                    [
                        'id' => 121,
                        'title' => 'iPhone 15 Pro',
                        'description' => 'Titanium smartphone',
                        'category' => 'smartphones',
                        'price' => 999.00,
                        'discountPercentage' => 10.0,
                        'rating' => 4.85,
                        'stock' => 25,
                        'brand' => 'Apple',
                        'thumbnail' => 'https://cdn.dummyjson.com/product-images/smartphones/iphone-15-pro/thumbnail.webp',
                        'reviews' => [['rating' => 5], ['rating' => 5]],
                    ],
                ],
                'total' => 1,
            ], 200),
        ]);

        $connector = new DummyJsonCatalogConnector();

        $this->assertSame('iphone', $connector->translateQuery('ايفون'));
        $this->assertSame('watch', $connector->translateQuery('ساعة'));

        $results = $connector->search('ايفون');
        $this->assertCount(1, $results);
        $this->assertSame('dummyjson', $results[0]->source);
        $this->assertSame('121', $results[0]->externalId);
        $this->assertSame('iPhone 15 Pro', $results[0]->title);
        $this->assertSame(999.0, $results[0]->price);
        $this->assertSame('Apple', $results[0]->brand);
        $this->assertSame('https://cdn.dummyjson.com/product-images/smartphones/iphone-15-pro/thumbnail.webp', $results[0]->imageUrl);
        $this->assertTrue($results[0]->isAvailable);
    }
}
