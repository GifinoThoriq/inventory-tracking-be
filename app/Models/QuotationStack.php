<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationStack extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_stack';

    protected $fillable = [
        'quotation_id',
        'stack_slug',
        'name',
        'is_active',
        'is_used_for_quotation'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function quotation_stack_bom()
    {
        return $this->hasMany(QuotationStackBOM::class, 'quotation_stack_id', 'id');
    }

    public function latest_quotation_bom()
    {
        return $this->hasOne(QuotationStackBOM::class, 'quotation_stack_id', 'id')->latest('created_at');
    }
}
