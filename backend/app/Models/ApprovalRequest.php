<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApprovalRequest extends Model
{
    protected $fillable = ['requester_id', 'sector', 'kind', 'subject_id', 'details', 'status', 'decided_by', 'decided_at'];
    protected $casts = ['details' => 'encrypted:array', 'decided_at' => 'datetime'];
}
