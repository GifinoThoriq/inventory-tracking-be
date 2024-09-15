<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CustomerContactPerson extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'customer_contact_person';

    protected $fillable = [
        'name',
        'customer_id',
        'cp_pid',
        'customer_category_id',
        'email',
        'nik',
        'phone',
        'wa_phone',
        'address',
        'city',
        'province',
        'country',
        'postal_code',
        'is_pic_company',
        'loyal_customer_program_id'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($customer_contact_person) {
            $customer_contact_person->cp_pid = $customer_contact_person->generateCPPid();
        });
    }

    protected function generateCPPid()
    {
        $datePrefix = now()->format('dmy'); // Get the current date in DDMMYY format
        $latestCustomer = self::where('cp_pid', 'like', 'CP' . $datePrefix . '%')
            ->orderBy('cp_pid', 'desc')
            ->first();

        if ($latestCustomer) {
            // Extract the numeric part of the customer_pid and increment it
            $lastNumber = (int) substr($latestCustomer->cp_pid, -4); // Change to -4 for up to 9999
            $newNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT); // Use 4 digits
        } else {
            $newNumber = '0001'; // Start with 0001 if no record exists
        }

        return 'CP' . $datePrefix . $newNumber;
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function pic()
    {
        return $this->hasMany(CustomerContactPersonPIC::class, 'contact_person_id', 'id');
    }

    public function customerCategory()
    {
        return $this->belongsTo(CustomerCategory::class, 'customer_category_id', 'id');
    }

    public function loyalCustomer()
    {
        return $this->belongsTo(LoyalCustomerProgram::class, 'loyal_customer_program_id', 'id');
    }

    public function attachments()
    {
        return $this->morphMany(CustomerAttachment::class, 'attachable')->where('type', 'identity_document');
    }

    public function profilePicture()
    {
        return $this->morphMany(CustomerAttachment::class, 'attachable')->where('type', 'profile_picture');
    }
}
