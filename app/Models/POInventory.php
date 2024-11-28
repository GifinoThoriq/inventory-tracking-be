<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class POInventory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'inventory_purchase_order';

    protected $fillable = [
        'po_number',
        'description',
        'total_price',
        'total_inventory_price',
        'total_additional_price',
        'tax',
        'date',
        'status',
        'telephone_billing',
        'telephone_shipping',
        'billing_id',
        'shipping_id',
        'type',
        'payment_term',
        'shipping_term',
        'remarks',
        'payment_due_date',
        'manufacture',
        'project_id',
        'discount_type',
        'discount',
        'address_shipping',
        'city_shipping',
        'province_shipping',
        'country_shipping',
        'postal_code_shipping',
        'address_billing',
        'city_billing',
        'province_billing',
        'country_billing',
        'postal_code_billing'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->po_number)) {
                $model->po_number = $model->generatePONumber();
            }
        });
    }

    public function generatePONumber()
    {
        $today = now()->format('Ymd');
        $latestOrder = static::whereDate('created_at', now()->toDateString())
            ->orderBy('po_number', 'desc')
            ->first();

        if ($latestOrder && preg_match('/(\d+)$/', $latestOrder->po_number, $matches)) {
            $lastSequence = intval($matches[1]);
        } else {
            $lastSequence = 0;
        }

        $newSequence = str_pad($lastSequence + 1, 4, '0', STR_PAD_LEFT);
        return 'SFM-' . $today . '-' . $newSequence;
    }

    public function pic()
    {
        return $this->hasMany(POInventoryPIC::class, 'po_id', 'id');
    }

    public function po_items()
    {
        return $this->hasMany(POItems::class, 'po_id', 'id');
    }

    public function po_additional_items()
    {
        return $this->hasMany(POAdditionalItems::class, 'po_id', 'id');
    }

    public function logs()
    {
        return $this->hasMany(POLogs::class, 'po_id', 'id');
    }

    // public function project()
    // {
    //     return $this->belongsTo(Project::class, 'shipping_id');
    // }

    public function manufacture_relation()
    {
        return $this->belongsTo(Manufacture::class, 'manufacture', 'id');
    }

    public function billing()
    {
        return $this->belongsTo(BillingAddress::class, 'billing_id', 'id');
    }

    public function shipping()
    {
        return $this->belongsTo(Warehouse::class, 'shipping_id', 'id');
    }

    public function billing_pic()
    {
        return $this->hasMany(POBillingPIC::class, 'po_id', 'id');
    }

    public function shipping_pic()
    {
        return $this->hasMany(POShippingPIC::class, 'po_id', 'id');
    }
}
