<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'suppliers';

    protected $fillable = [
        'name',
        'supplier_pid',
        'email',
        'nib',
        'phone',
        'wa_phone',
        'address',
        'city',
        'province',
        'country',
        'postal_code',
        'website',
        'maps_url',
        'type',
        'status',
        'supplier_source_id'
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($supplier) {
            $supplier->supplier_pid = $supplier->generateSupplierPid();
        });
    }

    protected function generateSupplierPid()
    {
        $datePrefix = now()->format('dmy'); // Get the current date in DDMMYY format
        $latestSupplier = self::where('supplier_pid', 'like', 'S' . $datePrefix . '%')
            ->orderBy('supplier_pid', 'desc')
            ->first();

        if ($latestSupplier) {
            // Extract the numeric part of the supplier_pid and increment it
            $lastNumber = (int) substr($latestSupplier->supplier_pid, -4); // Change to -4 for up to 9999
            $newNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT); // Use 4 digits
        } else {
            $newNumber = '0001'; // Start with 0001 if no record exists
        }

        return 'S' . $datePrefix . $newNumber;
    }

    public function contactPerson()
    {
        return $this->hasMany(SupplierContactPerson::class, 'supplier_id', 'id');
    }

    public function supplierProducts()
    {
        return $this->hasMany(SupplierProductMapping::class, 'supplier_id', 'id');
    }

    public function supplierSource()
    {
        return $this->belongsTo(SupplierSource::class, 'supplier_source_id', 'id');
    }

    public function pic()
    {
        return $this->hasMany(SupplierPIC::class, 'supplier_id', 'id');
    }

    public function attachments()
    {
        return $this->morphMany(CustomerAttachment::class, 'attachable');
    }

}
