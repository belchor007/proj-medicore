<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClinicSetting extends Model
{
    public const FIELDS = ['name', 'legal_name', 'cnpj', 'phone', 'email', 'postal_code', 'address', 'address_number', 'address_complement', 'district', 'city', 'state'];

    public $incrementing = false;
    protected $fillable = ['name', 'legal_name', 'cnpj', 'phone', 'email', 'postal_code', 'address', 'address_number', 'address_complement', 'district', 'city', 'state', 'version'];
    protected $casts = ['version' => 'integer'];
}
