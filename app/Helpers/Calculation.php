<?php

namespace App\Helpers;

class Calculation
{
    public static function calculateSellingPrice($product_cost, $price_factor)
    {
        $price = $product_cost * $price_factor;
        $sellingPrice = strval($price);

        return $sellingPrice;
    }

    public static function calculateProductCostAfterDiscount($price_list, $discount)
    {
        $product_cost = $price_list - ($price_list * ($discount / 100));
        $productCost = strval($product_cost);

        return $productCost;
    }

    public static function calculateProductCostAfterTax($product_cost, $tax)
    {
        $total_product_cost = $product_cost + ($product_cost * ($tax / 100));
        $totalProductCost = strval($total_product_cost);

        return $totalProductCost;
    }


    public static function calculateProductCostAfterDiscountPrice($price_list, $discount_price)
    {
        $product_cost = $price_list - $discount_price;
        $productCost = strval($product_cost);

        return $productCost;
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
        $price = ($final_selling_price - $unit_cost) / $final_selling_price;
        $grossMargin = $price * 100;
        $finalGrossMargin = strval($grossMargin);

        return $finalGrossMargin;
    }
}
