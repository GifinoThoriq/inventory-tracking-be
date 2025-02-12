<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationRevision extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_revision';

    protected $fillable = [
        'quotation_id',
        'revision',
        'total_price',
        'total_price_after_discount',
        'total_price_list',
        'total_price_list_after_discount',
        'gross_margin',
        'is_published',
        'installation_gross_margin',
        'total_installation_price',
        'total_installation_price_after_discount',
        'tax',
        'tax_price',
        'total_price_after_tax',
        'preliminaries',
        'supervision',
        'test_commisioning',
        'grand_total_cost',
        'grand_total_selling_price',
        'grand_total_gross_margin',
        'preliminaries_cost',
        'preliminaries_price_factor',
        'preliminaries_gross_margin',
        'supervision_cost',
        'supervision_price_factor',
        'supervision_gross_margin',
        'test_commisioning_cost',
        'test_commisioning_price_factor',
        'test_commisioning_gross_margin',
        'total_installation_addon_price',
        'total_installation_addon_price_after_discount',
        'total_installation_addon_gross_margin',
        'delivery_duration',
        'offer_applies',
        'type_of_work',
        'termin_payment',
        'discount_preliminaries',
        'discount_supervision',
        'discount_test_commisioning'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function quotation_items()
    {
        return $this->hasMany(QuotationItems::class, 'quotation_revision_id', 'id');
    }
}
