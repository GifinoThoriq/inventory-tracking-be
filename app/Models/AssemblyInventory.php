<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssemblyInventory extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'assembly_inventory';

    protected $fillable = [
        'no_ref',
        'date',
        'description',
        'total_price',
        'total_inventory_price',
        'total_additional_items_price',
        'status'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    // protected static function boot()
    // {
    //     parent::boot();

    //     static::creating(function ($model) {
    //         if (empty($model->no_ref)) {
    //             $model->no_ref = $model->generateNoRef();
    //         }
    //     });
    // }

    // public function generateNoRef()
    // {
    //     $today = now()->format('Ymd');
    //     $latestOrder = static::whereDate('created_at', now()->toDateString())
    //         ->orderBy('no_ref', 'desc')
    //         ->first();

    //     if ($latestOrder && preg_match('/(\d+)$/', $latestOrder->no_ref, $matches)) {
    //         $lastSequence = intval($matches[1]);
    //     } else {
    //         $lastSequence = 0;
    //     }

    //     $newSequence = str_pad($lastSequence + 1, 4, '0', STR_PAD_LEFT);
    //     return 'IP-' . $today . '-' . $newSequence;
    // }

    public function pic()
    {
        return $this->hasMany(AssemblyPIC::class, 'assembly_id', 'id');
    }

    public function assembly_items()
    {
        return $this->hasMany(AssemblyItems::class, 'assembly_id', 'id');
    }

    public function assembly_additional_items()
    {
        return $this->hasMany(AssemblyAdditionalItems::class, 'assembly_id', 'id');
    }

}
