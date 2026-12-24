<?php

namespace Tests\Feature;

use App\Livewire\CollectionPage;
use App\Livewire\Home;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Lunar\Models\Channel;
use Lunar\Models\Collection;
use Lunar\Models\Currency;
use Lunar\Models\CustomerGroup;
use Lunar\Models\Language;
use Lunar\Models\Price;
use Lunar\Models\ProductVariant;
use Tests\TestCase;

/**
 * Listing pages show one price per product, so they must never hydrate every
 * variant. Doing so ran the production app cluster out of memory.
 */
class ListingVariantLoadingTest extends TestCase
{
    use RefreshDatabase;

    protected Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();

        Language::factory()->create(['default' => true, 'code' => 'en']);
        $this->currency = Currency::factory()->create(['default' => true, 'decimal_places' => 2]);
        Channel::factory()->create(['handle' => 'webstore', 'default' => true]);
        CustomerGroup::factory()->create(['handle' => 'retail', 'default' => true]);
    }

    public function test_home_page_loads_one_variant_per_product(): void
    {
        $this->createProductWithVariants([1100, 2200, 3300]);
        $this->createProductWithVariants([4400, 5500, 6600]);

        $hydrated = $this->countHydratedVariants(function () {
            Livewire::test(Home::class)
                ->assertSee('11.00')
                ->assertSee('44.00')
                ->assertDontSee('22.00');
        });

        $this->assertSame(2, $hydrated);
    }

    public function test_home_page_sorts_by_the_displayed_price(): void
    {
        $expensive = $this->createProductWithVariants([4400, 100]);
        $cheap = $this->createProductWithVariants([1100, 9900]);

        $ids = Livewire::test(Home::class)->set('sort', 'price_asc')->get('products')->pluck('id')->all();

        $this->assertSame([$cheap->id, $expensive->id], $ids);
    }

    public function test_collection_page_loads_one_variant_per_product(): void
    {
        $collection = Collection::factory()->hasUrls(1, ['slug' => 'shirts', 'default' => true])->create();
        $collection->products()->attach([
            $this->createProductWithVariants([1100, 2200, 3300])->id => ['position' => 1],
            $this->createProductWithVariants([4400, 5500, 6600])->id => ['position' => 2],
        ]);

        $hydrated = $this->countHydratedVariants(function () {
            Livewire::test(CollectionPage::class, ['slug' => 'shirts'])
                ->assertSee('11.00')
                ->assertSee('44.00');
        });

        $this->assertSame(2, $hydrated);
    }

    public function test_display_variant_skips_deleted_variants(): void
    {
        $product = $this->createProductWithVariants([1100, 2200]);
        $variants = $product->variants()->orderBy('id')->get();
        $variants->first()->delete();

        $this->assertSame($variants->last()->id, $product->fresh()->displayVariant->id);
    }

    /**
     * Count distinct variants retrieved from the database during the callback.
     */
    protected function countHydratedVariants(callable $callback): int
    {
        $ids = [];
        ProductVariant::retrieved(function ($variant) use (&$ids) {
            $ids[$variant->id] = true;
        });

        $callback();

        return count($ids);
    }

    protected function createProductWithVariants(array $prices): Product
    {
        $product = Product::factory()->create(['status' => 'published']);

        foreach ($prices as $price) {
            $variant = ProductVariant::factory()->create(['product_id' => $product->id]);

            Price::factory()->create([
                'priceable_type' => $variant->getMorphClass(),
                'priceable_id' => $variant->id,
                'currency_id' => $this->currency->id,
                'price' => $price,
                'min_quantity' => 1,
            ]);
        }

        return $product;
    }
}
