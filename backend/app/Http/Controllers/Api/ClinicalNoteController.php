<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\QueueTicket;
use App\Models\QueueTicketOutcome;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClinicalNoteController extends Controller
{
    public function index(Request $request, Appointment $appointment)
    {
        $data = DB::transaction(function () use ($request, $appointment) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeDoctor($request, $appointment);
            $appointment->load(['patient:id,name', 'queueTicket:id,appointment_id,code,status,called_by']);
            $notes = ClinicalNote::where('appointment_id', $appointment->id)->orderBy('created_at')->orderBy('id')->get(['id', 'doctor_id', 'content', 'created_at']);
            $outcomes = QueueTicketOutcome::join('queue_tickets', 'queue_tickets.id', '=', 'queue_ticket_outcomes.queue_ticket_id')
                ->where('queue_tickets.appointment_id', $appointment->id)->where('queue_ticket_outcomes.doctor_id', $request->user()->id)
                ->orderBy('queue_ticket_outcomes.id')->get(['queue_ticket_outcomes.id', 'queue_ticket_outcomes.outcome', 'queue_ticket_outcomes.observation', 'queue_ticket_outcomes.created_at']);
            $this->audit($request, $appointment, 'clinical_viewed');
            return ['appointment' => $appointment->only('id', 'starts_at', 'ends_at', 'status', 'procedure_name', 'patient', 'queueTicket'), 'notes' => $notes, 'queue_outcomes' => $outcomes];
        }, 3);
        return response()->json($data)->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Appointment $appointment)
    {
        $this->authorizeDoctor($request, $appointment);
        $data = $request->validate(['content' => ['required', 'string', 'max:10000']]);
        $note = DB::transaction(function () use ($request, $appointment, $data) {
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeDoctor($request, $appointment);
            if (! in_array($appointment->status, ['arrived', 'completed'], true)) abort(409, 'É necessário registrar a chegada do paciente antes de adicionar evoluções.');
            if ($appointment->status === 'arrived') $this->calledTicket($request, $appointment);
            $note = ClinicalNote::create(['appointment_id' => $appointment->id, 'doctor_id' => $request->user()->id, 'content' => $data['content']]);
            $this->audit($request, $appointment, 'clinical_added');
            return $note;
        }, 3);
        return response()->json($note->only('id', 'doctor_id', 'content', 'created_at'), 201)->header('Cache-Control', 'no-store');
    }

    public function complete(Request $request, Appointment $appointment)
    {
        $this->authorizeDoctor($request, $appointment);
        $appointment = DB::transaction(function () use ($request, $appointment) {
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeDoctor($request, $appointment);
            if ($appointment->status === 'completed') return $appointment;
            if ($appointment->status !== 'arrived') abort(409, 'É necessário registrar a chegada do paciente antes de concluir.');
            $ticket = $this->calledTicket($request, $appointment);
            if (! ClinicalNote::where('appointment_id', $appointment->id)->exists()) abort(409, 'Registre uma evolução antes de concluir o atendimento.');
            $appointment->update(['status' => 'completed']);
            $ticket->update(['status' => 'completed']);
            DB::table('queue_ticket_audit_logs')->insert(['queue_ticket_id' => $ticket->id, 'user_id' => $request->user()->id, 'action' => 'completed', 'created_at' => now()]);
            $this->audit($request, $appointment, 'clinical_completed');
            return $appointment;
        }, 3);
        return response()->json(['status' => $appointment->status])->header('Cache-Control', 'no-store');
    }

    private function authorizeDoctor(Request $request, Appointment $appointment): void
    {
        abort_unless((int) $request->user()->id === (int) $appointment->doctor_id, 403);
    }

    private function calledTicket(Request $request, Appointment $appointment): QueueTicket
    {
        $ticket = QueueTicket::where('appointment_id', $appointment->id)->lockForUpdate()->first();
        if (! $ticket || $ticket->status !== 'called' || (int) $ticket->called_by !== (int) $request->user()->id) abort(409, 'Chame a senha deste paciente antes de registrar ou concluir o atendimento.');
        return $ticket;
    }

    private function audit(Request $request, Appointment $appointment, string $action): void
    {
        DB::table('appointment_audit_logs')->insert(['user_id' => $request->user()->id, 'appointment_id' => $appointment->id, 'action' => $action, 'created_at' => now()]);
    }
}
