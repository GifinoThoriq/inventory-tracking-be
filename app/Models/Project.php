<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'project';

    protected $fillable = [
        'project_pid',
        'name',
        'issue_date',
        'customer_id',
        'project_category',
        'remarks',
        'address',
        'city',
        'province',
        'country',
        'postal_code',
        'maps_url',
        'segmentation_id',
        'customer_firm_id',
        'competitor',
        'year',
        'month',
        'status',
        'reason_failed'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    // protected static function boot()
    // {
    //     parent::boot();

    //     static::creating(function ($project) {
    //         $project->project_pid = $project->generateProjectrPid();
    //     });
    // }

    // protected function generateProjectrPid()
    // {
    //     $datePrefix = now()->format('dmy'); // Get the current date in DDMMYY format
    //     $latestProject = self::where('project_pid', 'like', 'PR' . $datePrefix . '%')
    //         ->orderBy('project_pid', 'desc')
    //         ->first();

    //     if ($latestProject) {
    //         // Extract the numeric part of the project_pid and increment it
    //         $lastNumber = (int) substr($latestProject->project_pid, -4); // Change to -4 for up to 9999
    //         $newNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT); // Use 4 digits
    //     } else {
    //         $newNumber = '0001'; // Start with 0001 if no record exists
    //     }

    //     return 'PR' . $datePrefix . $newNumber;
    // }

    public function segmentation()
    {
        return $this->belongsTo(Segmentation::class, 'segmentation_id', 'id');
    }

    public function customer_firm()
    {
        return $this->belongsTo(CustomerFirm::class, 'customer_firm_id', 'id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function pic()
    {
        return $this->hasMany(ProjectPIC::class, 'project_id', 'id');
    }

    public function dce_pic()
    {
        return $this->hasMany(ProjectDCEPIC::class, 'project_id', 'id');
    }

    public function specification()
    {
        return $this->hasMany(ProjectSpecification::class, 'project_id', 'id');
    }

    public function material()
    {
        return $this->hasMany(ProjectMaterial::class, 'project_id', 'id');
    }

    public function quotation()
    {
        return $this->hasMany(Quotation::class, 'project_id', 'id');
    }

    public function latest_quotation_revision()
{
    return $this->hasOne(Quotation::class, 'project_id', 'id')->latest('created_at');
}
}
