<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Appointment extends Model
{
    protected $fillable = ['patient_id', 'doctor_id', 'starts_at', 'ends_at', 'status', 'procedure_name'];

    public function patient(): BelongsTo { return $this->belongsTo(Patient::class); }
    public function doctor(): BelongsTo { return $this->belongsTo(User::class, 'doctor_id'); }
    public function charge() { return $this->hasOne(AppointmentCharge::class); }
    public function queueTicket() { return $this->hasOne(QueueTicket::class); }
}
