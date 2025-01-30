<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class QuotationRevisionLog extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'quotation_revision_log';

    protected $fillable = [
        'quotation_id',
        'quotation_revision',
        'employee_id',
        'message',
        'date'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'user_id');
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_id', 'id');
    }
}
