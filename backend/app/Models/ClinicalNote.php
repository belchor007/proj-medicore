<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicalNote extends Model
{
    protected $fillable = ['appointment_id', 'doctor_id', 'content'];

    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }
}
