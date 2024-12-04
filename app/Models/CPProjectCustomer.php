<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CPProjectCustomer extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'project_customer_contact_person';

    protected $fillable = [
        'project_customer_id',
        'cp_customer_id'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function project_customer()
    {
        return $this->belongsTo(ProjectCustomer::class, 'project_customer_id', 'id');
    }

    public function customer_cp()
    {
        return $this->belongsTo(CustomerContactPerson::class, 'cp_customer_id', 'id');
    }
}
