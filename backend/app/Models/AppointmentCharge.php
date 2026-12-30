<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppointmentCharge extends Model
{
    protected $fillable = ['appointment_id', 'amount_cents', 'status', 'version', 'paid_at', 'paid_by', 'payment_method'];
    protected $casts = ['amount_cents' => 'integer', 'version' => 'integer', 'paid_at' => 'datetime'];
}
