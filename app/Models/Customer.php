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
        'customer_category_id',
        'email',
        'nik',
        'phone',
        'pic',
        'address',
        'status',
        'type'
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
    
    public function customerCategory()
    {
        return $this->belongsTo(CustomerCategory::class, 'customer_category_id', 'id');
    }

    public function pic()
    {
        return $this->belongsTo(Employee::class, 'pic', 'user_id');
    }
}
