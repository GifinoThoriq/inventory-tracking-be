<?php

namespace App\Helpers;

class Calculation
{
    public static function calculateSellingPrice($unit_cost)
    {
        $unitCost = floatval($unit_cost);
        $sellingPrice = ($unitCost * 2);

        return $sellingPrice;
    }

    public static function calculateSellingPriceAfterDiscount($selling_price, $discount)
    {
        $discountPercentage = floatval($discount);
        $discountAmount = ($selling_price * $discountPercentage) / 100;
        $finalSellingPrice = $selling_price - $discountAmount;

        return $finalSellingPrice;
    }

    public static function calculateGrossMargin($final_selling_price, $unit_cost)
    {
        $unitCost = floatval($unit_cost);
        $price = ($final_selling_price - $unitCost) / $final_selling_price;
        $grossMargin = $price * 100;
        
        return $grossMargin;
    }
}