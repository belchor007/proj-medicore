<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QueueTicket extends Model
{
    protected $fillable = ['appointment_id', 'queue_date', 'number', 'code', 'category', 'status', 'issued_by', 'called_by', 'called_at', 'queued_at', 'call_version', 'queue_order'];
    protected $casts = ['called_at' => 'datetime', 'call_version' => 'integer'];

    public function appointment() { return $this->belongsTo(Appointment::class); }
}
