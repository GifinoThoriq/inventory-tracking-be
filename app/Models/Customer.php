<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'customers';

    protected $fillable = [
        'name',
        'customer_pid',
        'email',
        'nib',
        'phone',
        'wa_phone',
        'address',
        'address_line_2',
        'address_line_3',
        'city',
        'province',
        'country',
        'postal_code',
        'website',
        'maps_url',
        'status',
        'type',
        'customer_firm_id',
        'loyal_customer_program_id',
        'customer_sector_id'
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($customer) {
            $customer->customer_pid = $customer->generateCustomerPid();
        });
    }

    protected function generateCustomerPid()
    {
        $datePrefix = now()->format('dmy'); // Get the current date in DDMMYY format
        $latestCustomer = self::where('customer_pid', 'like', 'C' . $datePrefix . '%')
            ->orderBy('customer_pid', 'desc')
            ->first();

        if ($latestCustomer) {
            // Extract the numeric part of the customer_pid and increment it
            $lastNumber = (int) substr($latestCustomer->customer_pid, -4); // Change to -4 for up to 9999
            $newNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT); // Use 4 digits
        } else {
            $newNumber = '0001'; // Start with 0001 if no record exists
        }

        return 'C' . $datePrefix . $newNumber;
    }

    public function billingAddresses()
    {
        return $this->hasMany(CustomerBillingAddress::class, 'customer_id', 'id');
    }

    public function contactPerson()
    {
        return $this->hasMany(CustomerContactPerson::class, 'customer_id', 'id');
    }

    public function pic()
    {
        return $this->hasMany(CustomerPIC::class, 'customer_id', 'id');
    }

    public function loyalCustomer()
    {
        return $this->belongsTo(LoyalCustomerProgram::class, 'loyal_customer_program_id', 'id');
    }

    public function customerSector()
    {
        return $this->belongsTo(CustomerSector::class, 'customer_sector_id', 'id');
    }

    public function customerFirm()
    {
        return $this->belongsTo(CustomerFirm::class, 'customer_firm_id', 'id');
    }

    public function attachments() {
        return $this->morphMany(CustomerAttachment::class, 'attachable');
    }
}
