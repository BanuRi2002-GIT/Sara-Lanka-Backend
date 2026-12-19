<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Commission setting of each supplier code (the supplier commission screen).
 * This table is the only source of commission; a supplier code that is not in it
 * has no commission.
 */
class SupplierCommission extends Model
{
    public const BY_QUANTITY = 'Q'; // commission_value is Rs. per kg
    public const BY_SALES = 'S';    // commission_value is % of the sale value

    protected $fillable = [
        'supplier_code',
        'supplier_name',
        'short_key',
        'commission_type',
        'commission_value',
    ];

    /**
     * Commission per kg for a supplier's sale at this price:
     *   Q -> the value itself       (6   -> Rs. 6 for every kg, 15 kg -> Rs. 90)
     *   S -> that % of the price    (10% -> 10% of the sale total)
     * Never more than the price, so the supplier's amount cannot go below zero.
     */
    public static function amountFor($supplierCode, $pricePerKg): float
    {
        $price = (float) $pricePerKg;
        $code = strtoupper(trim((string) $supplierCode));
        if ($price <= 0 || $code === '') {
            return 0.00;
        }

        $setting = static::where('supplier_code', $code)->first();
        if (! $setting) {
            return 0.00;
        }

        $value = (float) $setting->commission_value;
        $amount = $setting->commission_type === self::BY_SALES ? $price * $value / 100 : $value;

        return round(min($amount, $price), 2);
    }
}
