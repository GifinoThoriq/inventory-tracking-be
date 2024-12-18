<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationStackBOM extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_stack_bom';

    protected $fillable = [
        'quotation_stack_id',
        'bom_quotation_path',
        'stack_revision_quotation',
        'stack_bom_contract',
        'bom_contract_rev_path',
        'revision_contract',
        'total_price'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function quotation_stack_items()
    {
        return $this->hasMany(QuotationStackItems::class, 'quotation_stack_bom_id', 'id');
    }
}
