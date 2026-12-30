<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MedicalRecordEntry extends Model
{
    protected $fillable = ['patient_id', 'doctor_id', 'category', 'content'];

    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }
}
