<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    protected $fillable = [
        'name',
        'cpf',
        'birth_date',
        'phone',
        'email',
        'address',
        'postal_code',
        'address_number',
        'address_complement',
        'gender',
        'health_insurance',
        'health_insurance_ans_id',
        'health_insurance_number',
    ];
}
