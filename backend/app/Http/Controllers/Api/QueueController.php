<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\QueueTicket;
use App\Models\QueueTicketOutcome;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class QueueController extends Controller
{
    public function doctor(Request $request)
    {
        $doctorId = $request->user()->id;
        $active = QueueTicket::with(['appointment.patient:id,name'])->where('status', 'called')
            ->whereHas('appointment', fn ($query) => $query->where('doctor_id', $doctorId))->first();
        $waiting = QueueTicket::where('status', 'waiting')->where('queue_date', now('America/Sao_Paulo')->toDateString())
            ->whereHas('appointment', fn ($query) => $query->where('doctor_id', $doctorId)->where('status', 'arrived'))->count();
        $emergencies = QueueTicket::where('status', 'waiting')->where('category', 'emergency')->where('queue_date', now('America/Sao_Paulo')->toDateString())
            ->whereHas('appointment', fn ($query) => $query->where('doctor_id', $doctorId)->where('status', 'arrived'))->count();
        return response()->json(['active' => $active ? $this->doctorView($active) : null, 'waiting_count' => $waiting, 'emergency_waiting_count' => $emergencies])->header('Cache-Control', 'no-store');
    }

    public function callNext(Request $request)
    {
        $ticket = DB::transaction(function () use ($request) {
            $doctor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($doctor->is_active && $doctor->role === 'medico', 403);
            $active = QueueTicket::where('status', 'called')->whereHas('appointment', fn ($query) => $query->where('doctor_id', $doctor->id))->exists();
            if ($active) abort(409, 'Finalize o atendimento atual antes de chamar a próxima senha.');
            $ticket = QueueTicket::join('appointments', 'appointments.id', '=', 'queue_tickets.appointment_id')
                ->where('appointments.doctor_id', $doctor->id)->where('appointments.status', 'arrived')
                ->where('queue_tickets.status', 'waiting')->where('queue_tickets.queue_date', now('America/Sao_Paulo')->toDateString())
                ->orderByRaw("CASE queue_tickets.category WHEN 'emergency' THEN 1 WHEN 'preferential' THEN 2 WHEN 'intermediate' THEN 3 WHEN 'orthopedics' THEN 4 WHEN 'normal' THEN 5 ELSE 6 END")
                ->orderBy('queue_tickets.queue_order')->orderBy('queue_tickets.id')
                ->select('queue_tickets.*')->lockForUpdate()->first();
            if (! $ticket) abort(409, 'Não há pacientes aguardando você hoje.');
            $ticket->update(['status' => 'called', 'called_by' => $doctor->id, 'called_at' => now(), 'call_version' => $ticket->call_version + 1]);
            DB::table('queue_ticket_audit_logs')->insert(['queue_ticket_id' => $ticket->id, 'user_id' => $doctor->id, 'action' => 'called', 'created_at' => now()]);
            return $ticket->load('appointment.patient:id,name');
        }, 3);
        return response()->json($this->doctorView($ticket))->header('Cache-Control', 'no-store');
    }

    public function closeWithoutAttendance(Request $request)
    {
        $data = $request->validate(['outcome' => ['required', Rule::in(['no_show', 'other'])], 'observation' => ['required', 'string', 'min:3', 'max:1000'], 'appointment_id' => ['required', 'integer', 'min:1'], 'call_version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $data) {
            $doctor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($doctor->is_active && $doctor->role === 'medico', 403);
            $active = QueueTicket::where('status', 'called')->whereHas('appointment', fn ($query) => $query->where('doctor_id', $doctor->id))->first(['id', 'appointment_id']);
            if (! $active) abort(409, 'Não há chamada ativa para encerrar.');
            $appointment = Appointment::whereKey($active->appointment_id)->lockForUpdate()->firstOrFail();
            $ticket = QueueTicket::whereKey($active->id)->lockForUpdate()->firstOrFail();
            if ($ticket->status !== 'called' || (int) $ticket->called_by !== $doctor->id || (int) $appointment->doctor_id !== $doctor->id || $appointment->status !== 'arrived' || $appointment->id !== (int) $data['appointment_id'] || $ticket->call_version !== (int) $data['call_version']) abort(409, 'A chamada mudou. Atualize a tela.');
            if (! $ticket->called_at || now()->lt($ticket->called_at->copy()->addMinutes(10))) abort(409, 'É necessário aguardar 10 minutos após a chamada para encerrá-la sem atendimento.');
            if (ClinicalNote::where('appointment_id', $appointment->id)->exists()) abort(409, 'Este atendimento já possui evolução e deve ser concluído normalmente.');
            QueueTicketOutcome::create(['queue_ticket_id' => $ticket->id, 'doctor_id' => $doctor->id, 'outcome' => $data['outcome'], 'observation' => $data['observation']]);
            $status = $data['outcome'] === 'no_show' ? 'no_show' : 'not_attended';
            $ticket->update(['status' => $status]);
            $appointment->update(['status' => $status]);
            DB::table('queue_ticket_audit_logs')->insert(['queue_ticket_id' => $ticket->id, 'user_id' => $doctor->id, 'action' => $status, 'created_at' => now()]);
            DB::table('appointment_audit_logs')->insert(['appointment_id' => $appointment->id, 'user_id' => $doctor->id, 'action' => $status, 'created_at' => now()]);
        }, 3);
        return response()->json(['message' => 'Chamada encerrada sem atendimento.'])->header('Cache-Control', 'no-store');
    }

    public function reissue(Request $request, Appointment $appointment)
    {
        $ticket = DB::transaction(function () use ($request, $appointment) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $ticket = QueueTicket::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            $today = now('America/Sao_Paulo')->toDateString();
            if ($appointment->status !== 'arrived' || ! $ticket || $ticket->status !== 'waiting' || $ticket->queue_date >= $today) abort(409, 'Só é possível renovar uma senha de espera de um dia anterior.');
            $previousCode = $ticket->code;
            $previousDay = $ticket->queue_date;
            DB::table('queue_daily_counters')->insertOrIgnore(['queue_date' => $today, 'last_number' => 0]);
            $counter = DB::table('queue_daily_counters')->where('queue_date', $today)->lockForUpdate()->first();
            $number = $counter->last_number + 1;
            DB::table('queue_daily_counters')->where('queue_date', $today)->update(['last_number' => $number]);
            $ticket->update(['queue_date' => $today, 'number' => $number, 'code' => 'A-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT), 'queued_at' => now()]);
            $order = DB::table('queue_ticket_audit_logs')->insertGetId(['queue_ticket_id' => $ticket->id, 'user_id' => $request->user()->id, 'action' => 'reissued', 'previous_code' => $previousCode, 'previous_queue_date' => $previousDay, 'created_at' => now()]);
            $ticket->update(['queue_order' => $order]);
            return $ticket;
        }, 3);
        return response()->json(['code' => $ticket->code])->header('Cache-Control', 'no-store');
    }

    public function display()
    {
        $codes = DB::table('queue_ticket_audit_logs as ql')->join('queue_tickets as qt', 'qt.id', '=', 'ql.queue_ticket_id')
            ->where('qt.queue_date', now('America/Sao_Paulo')->toDateString())->where('ql.action', 'called')
            ->whereIn('qt.status', ['called', 'completed'])->groupBy('qt.id', 'qt.code')->orderByRaw('MAX(ql.id) DESC')->limit(6)->get(['qt.code']);
        return response()->json(['tickets' => $codes])->header('Cache-Control', 'no-store');
    }

    private function doctorView(QueueTicket $ticket): array
    {
        $remaining = $ticket->called_at ? (int) ceil(max(0, now()->diffInSeconds($ticket->called_at->copy()->addMinutes(10), false))) : 600;
        return ['code' => $ticket->code, 'category' => $ticket->category, 'appointment_id' => $ticket->appointment_id,
            'patient_name' => $ticket->appointment->patient->name, 'procedure_name' => $ticket->appointment->procedure_name, 'called_at' => $ticket->called_at, 'call_version' => $ticket->call_version, 'close_after_seconds' => $remaining];
    }
}
