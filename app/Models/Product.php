<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Lunar\Models\Product as LunarProduct;
use Lunar\Models\ProductVariant;

class Product extends LunarProduct
{
    /**
     * The single variant whose price represents the product in listings.
     *
     * Products can have well over 100 variants (size x colour). Listing pages
     * must eager load this instead of `variants`, otherwise every variant and
     * price in the catalogue is hydrated on each request.
     */
    public function displayVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::modelClass())->oldestOfMany();
    }
}
