<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QueueTicketOutcome extends Model
{
    protected $fillable = ['queue_ticket_id', 'doctor_id', 'outcome', 'observation'];
    protected $casts = ['observation' => 'encrypted'];
}
