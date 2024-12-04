<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ProjectCustomer extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'project_customer';

    protected $fillable = [
        'project_id',
        'customer_id',
        'customer_sector_id'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id', 'id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function customer_sector()
    {
        return $this->belongsTo(CustomerSector::class, 'customer_sector_id', 'id');
    }

    public function cp_customer()
    {
        return $this->hasMany(CPProjectCustomer::class, 'project_customer_id', 'id');
    }

}
