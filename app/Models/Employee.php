<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Employee extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'employee';

    protected $fillable = [
        'name',
        'email',
        'employee_pid',
        'user_id',
        'nik',
        'phone',
        'address',
        'status',
        'join_date',
        'employee_contract_id'
    ];

    protected $hidden = [
        "created_at",
        "updated_at"
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($employee) {
            $employee->employee_pid = $employee->generateEmployeePid();
        });
    }

    protected function generateEmployeePid()
    {
        $datePrefix = now()->format('dmy'); // Get the current date in DDMMYY format
        $latestEmployee = self::where('employee_pid', 'like', 'E' . $datePrefix . '%')
            ->orderBy('employee_pid', 'desc')
            ->first();

        if ($latestEmployee) {
            // Extract the numeric part of the employee_pid and increment it
            $lastNumber = (int) substr($latestEmployee->employee_pid, -4); // Change to -4 for up to 9999
            $newNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT); // Use 4 digits
        } else {
            $newNumber = '0001'; // Start with 0001 if no record exists
        }

        return 'E' . $datePrefix . $newNumber;
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function contract()
    {
        return $this->belongsTo(EmployeeContract::class, 'employee_contract_id', 'id');
    }
}
