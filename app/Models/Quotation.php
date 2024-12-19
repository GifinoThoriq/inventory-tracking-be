<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Quotation extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation';

    protected $fillable = [
        'quotation_no',
        'project_id',
        'customer_id',
        'prepared_by',
        'revision',
        'issued_date',
        'total_price',
        'is_published',
        'is_create_quotation_total'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id', 'id');
    }

    public function customer_data()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function quotation_items()
    {
        return $this->hasMany(QuotationItems::class, 'quotation_id', 'id');
    }

    public function quotation_stack()
    {
        return $this->hasMany(QuotationStack::class, 'quotation_id', 'id');
    }

    public function prepared_by_data()
    {
        return $this->belongsTo(Employee::class, 'prepared_by', 'id');
    }

    public function quotation_cp_attention()
    {
        return $this->hasMany(QuotationCPAttention::class, 'quotation_id', 'id');
    }
}
