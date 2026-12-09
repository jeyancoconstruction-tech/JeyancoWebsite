<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An Excel payroll uploaded for one week, to compare the system's payroll
 * with (Payroll Records › Payroll check). Kept as evidence; never changes
 * the payroll.
 */
class PayrollCheck extends Model
{
    protected $fillable = [
        'week_start', 'site_id', 'file_name', 'file_type', 'file_data', 'file_hash',
        'columns', 'rows', 'pairs', 'uploaded_by',
    ];

    protected $hidden = ['file_data'];

    protected $casts = [
        'week_start' => 'date',
        'columns'    => 'array',
        'rows'       => 'array',
        'pairs'      => 'array',
    ];

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
