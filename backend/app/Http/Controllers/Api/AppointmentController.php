<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\User;
use App\Models\ApprovalRequest;
use App\Models\QueueTicket;
use App\Services\ApprovalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AppointmentController extends Controller
{
    public function doctors()
    {
        return User::where('role', 'medico')->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    public function index(Request $request)
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], 'America/Sao_Paulo');
        $query = Appointment::with(['patient:id,name', 'doctor:id,name', 'queueTicket:id,appointment_id,code,status,category,queue_date'])
            ->where('starts_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('starts_at', '<', $start->addDay()->format('Y-m-d H:i:s'));
        if ($request->user()->role === 'medico') $query->where('doctor_id', $request->user()->id);
        return $query->orderBy('starts_at')->orderBy('id')->get();
    }

    /** Retorna contagens de consultas não canceladas por dia, sem dados dos pacientes. */
    public function calendar(Request $request)
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $start = CarbonImmutable::createFromFormat('!Y-m', $data['month'], 'America/Sao_Paulo');
        $query = Appointment::query()->where('status', '!=', 'cancelled')
            ->where('starts_at', '>=', $start->format('Y-m-d H:i:s'))
            ->where('starts_at', '<', $start->addMonth()->format('Y-m-d H:i:s'));
        if ($request->user()->role === 'medico') $query->where('doctor_id', $request->user()->id);
        return $query->selectRaw('DATE(starts_at) as date, COUNT(*) as total')
            ->groupByRaw('DATE(starts_at)')->orderBy('date')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validateAppointment($request);
        if (! in_array($data['status'], ['scheduled', 'confirmed'], true)) throw ValidationException::withMessages(['status' => 'Novas consultas devem começar como agendadas ou confirmadas.']);
        $appointment = DB::transaction(function () use ($data, $request) {
            $this->lockDoctors([$data['doctor_id']]);
            $this->assertDoctorAndAvailability($data);
            $appointment = Appointment::create($data);
            $this->audit($request, $appointment, 'created');
            return $appointment;
        }, 3);
        return response()->json($appointment->load(['patient:id,name', 'doctor:id,name']), 201);
    }

    public function update(Request $request, Appointment $appointment)
    {
        $data = $this->validateAppointment($request);
        $appointment = DB::transaction(function () use ($data, $request, $appointment) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if (isset($data['expected'])) {
                $expected = $data['expected'];
                if ((int) $appointment->patient_id !== (int) $expected['patient_id'] || (int) $appointment->doctor_id !== (int) $expected['doctor_id'] || $appointment->starts_at !== str_replace('T', ' ', $expected['starts_at']).':00' || $appointment->ends_at !== str_replace('T', ' ', $expected['ends_at']).':00' || $appointment->status !== $expected['status']) {
                    abort(409, 'Esta consulta foi alterada por outro usuário. Atualize a agenda antes de editar novamente.');
                }
                unset($data['expected']);
            }
            $timeChanged = $appointment->starts_at !== $data['starts_at'] || $appointment->ends_at !== $data['ends_at'];
            if ($appointment->status !== $data['status'] && (in_array($data['status'], ['arrived', 'completed', 'no_show', 'not_attended'], true) || (in_array($appointment->status, ['arrived', 'completed'], true) && $data['status'] !== 'cancelled') || ($appointment->status === 'no_show' && ! $timeChanged && $data['status'] !== 'cancelled'))) {
                abort(409, 'Chegada e conclusão devem seguir os fluxos de check-in e atendimento.');
            }
            if ($data['status'] === 'rescheduled' && $appointment->status !== 'rescheduled' && ! $timeChanged) abort(409, 'Altere a data ou horário para remarcar a consulta.');
            if ($data['status'] === 'cancelled' && $appointment->status !== 'cancelled') {
                foreach (['patient_id', 'doctor_id', 'starts_at', 'ends_at'] as $field) {
                    if ((string) $appointment->$field !== (string) $data[$field]) abort(409, 'Solicite o cancelamento separadamente de outras alterações.');
                }
                if (array_key_exists('procedure_name', $data) && $appointment->procedure_name !== $data['procedure_name']) abort(409, 'Solicite o cancelamento separadamente de outras alterações.');
                return $this->requestCancellation($request, $appointment);
            }
            if (QueueTicket::where('appointment_id', $appointment->id)->exists() && ($timeChanged || $appointment->status !== $data['status'] || (int) $appointment->patient_id !== (int) $data['patient_id'] || (int) $appointment->doctor_id !== (int) $data['doctor_id'] || (array_key_exists('procedure_name', $data) && $appointment->procedure_name !== $data['procedure_name']))) abort(409, 'Após emitir uma senha, não é possível alterar ou reabrir a consulta por esta tela.');
            if ($timeChanged && in_array($appointment->status, ['arrived', 'completed'], true)) abort(409, 'Não é possível remarcar uma consulta após a chegada do paciente.');
            if (ClinicalNote::where('appointment_id', $appointment->id)->exists()) {
                if ((int) $appointment->doctor_id !== (int) $data['doctor_id'] || (int) $appointment->patient_id !== (int) $data['patient_id']) {
                    abort(409, 'Não é possível trocar o médico ou paciente de uma consulta com evoluções registradas.');
                }
                if ($appointment->starts_at !== $data['starts_at'] || $appointment->ends_at !== $data['ends_at']) {
                    abort(409, 'Não é possível remarcar uma consulta com evoluções registradas.');
                }
                if (! in_array($data['status'], ['arrived', 'completed'], true)) {
                    abort(409, 'Não é possível alterar para essa situação uma consulta com evoluções registradas.');
                }
                if ($appointment->status === 'completed' && $data['status'] !== 'completed') {
                    abort(409, 'Não é possível reabrir uma consulta concluída com evoluções registradas.');
                }
            }
            if ((int) $appointment->patient_id !== (int) $data['patient_id'] && DB::table('appointment_charges')->where('appointment_id', $appointment->id)->exists()) {
                abort(409, 'Não é possível trocar o paciente de uma consulta com valor registrado.');
            }
            if ((int) $appointment->patient_id !== (int) $data['patient_id'] || (int) $appointment->doctor_id !== (int) $data['doctor_id']) {
                if ($appointment->starts_at !== $data['starts_at'] || $appointment->ends_at !== $data['ends_at'] || $appointment->status !== $data['status'] || (array_key_exists('procedure_name', $data) && $appointment->procedure_name !== $data['procedure_name'])) abort(409, 'Solicite a troca de paciente ou médico separadamente de outras alterações.');
                $this->lockDoctors([$appointment->doctor_id, $data['doctor_id']]);
                $this->assertDoctorAndAvailability($data, $appointment, true);
                $version = DB::table('appointment_charges')->where('appointment_id', $appointment->id)->lockForUpdate()->value('version');
                return ApprovalService::request($request->user(), 'appointment_assignment', $appointment->id, ['before' => ApprovalService::appointmentSnapshot($appointment), 'patient_id' => (int) $data['patient_id'], 'doctor_id' => (int) $data['doctor_id'], 'charge_version' => $version === null ? null : (int) $version]);
            }
            $this->lockDoctors([$appointment->doctor_id, $data['doctor_id']]);
            if ($timeChanged && $data['status'] !== 'cancelled' && in_array($appointment->status, ['scheduled', 'confirmed', 'rescheduled', 'no_show', 'cancelled'], true)) $data['status'] = 'rescheduled';
            $scheduleChanged = (int) $appointment->doctor_id !== (int) $data['doctor_id'] || $appointment->starts_at !== $data['starts_at'] || $appointment->ends_at !== $data['ends_at'];
            $this->assertDoctorAndAvailability($data, $appointment, $scheduleChanged || $appointment->status === 'cancelled' && $data['status'] !== 'cancelled');
            $appointment->update($data);
            $this->audit($request, $appointment, 'updated');
            return $appointment;
        }, 3);
        if ($appointment instanceof ApprovalRequest) return response()->json(['message' => 'Alteração enviada para aprovação; a consulta ainda não foi alterada.', 'approval_id' => $appointment->id], 202);
        return $appointment->load(['patient:id,name', 'doctor:id,name']);
    }

    public function checkIn(Request $request, Appointment $appointment)
    {
        $data = $request->validate(['category' => ['required', Rule::in(['emergency', 'preferential', 'intermediate', 'orthopedics', 'normal'])]]);
        $appointment = DB::transaction(function () use ($appointment, $request, $data) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $ticket = QueueTicket::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            $appointmentDay = substr($appointment->starts_at, 0, 10);
            $today = now('America/Sao_Paulo')->toDateString();
            if ($appointmentDay !== $today && ! ($appointmentDay < $today && $appointment->status === 'arrived' && ! $ticket)) {
                abort(409, 'O check-in só pode ser feito no dia da consulta.');
            }
            if (! in_array($appointment->status, ['scheduled', 'confirmed', 'rescheduled', 'no_show', 'arrived'], true)) {
                abort(409, 'A chegada só pode ser registrada para consultas agendadas ou confirmadas.');
            }
            if ($ticket && $ticket->category !== $data['category']) abort(409, 'A consulta já possui uma senha com outra categoria.');
            if ($ticket && $ticket->status === 'no_show' && $appointment->status === 'no_show' && $ticket->queue_date === now('America/Sao_Paulo')->toDateString()) {
                $ticket->update(['status' => 'waiting', 'called_by' => null, 'called_at' => null, 'queued_at' => now()]);
                $order = DB::table('queue_ticket_audit_logs')->insertGetId(['queue_ticket_id' => $ticket->id, 'user_id' => $request->user()->id, 'action' => 'requeued', 'created_at' => now()]);
                $ticket->update(['queue_order' => $order]);
            } elseif ($ticket && ! in_array($ticket->status, ['waiting', 'called'], true)) abort(409, 'A senha desta consulta já foi encerrada.');
            if (! $ticket) {
                DB::table('queue_daily_counters')->insertOrIgnore(['queue_date' => $today, 'last_number' => 0]);
                $counter = DB::table('queue_daily_counters')->where('queue_date', $today)->lockForUpdate()->first();
                $number = $counter->last_number + 1;
                DB::table('queue_daily_counters')->where('queue_date', $today)->update(['last_number' => $number]);
                $ticket = QueueTicket::create(['appointment_id' => $appointment->id, 'queue_date' => $today, 'number' => $number, 'code' => 'A-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT), 'category' => $data['category'], 'status' => 'waiting', 'issued_by' => $request->user()->id, 'queued_at' => now()]);
                $order = DB::table('queue_ticket_audit_logs')->insertGetId(['queue_ticket_id' => $ticket->id, 'user_id' => $request->user()->id, 'action' => 'issued', 'created_at' => now()]);
                $ticket->update(['queue_order' => $order]);
            }
            if ($appointment->status !== 'arrived') { $appointment->update(['status' => 'arrived']); $this->audit($request, $appointment, 'checked_in'); }
            return $appointment;
        }, 3);
        return $appointment->load(['patient:id,name', 'doctor:id,name', 'queueTicket:id,appointment_id,code,status,category,queue_date']);
    }

    public function noShow(Request $request, Appointment $appointment)
    {
        $appointment = DB::transaction(function () use ($request, $appointment) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ($appointment->status === 'no_show') return $appointment;
            if (! in_array($appointment->status, ['scheduled', 'confirmed', 'rescheduled'], true) || $appointment->starts_at > now('America/Sao_Paulo')->format('Y-m-d H:i:s')) abort(409, 'A falta só pode ser registrada após o horário agendado, antes da chegada.');
            $appointment->update(['status' => 'no_show']);
            $this->audit($request, $appointment, 'no_show');
            return $appointment;
        }, 3);
        return $appointment->load(['patient:id,name', 'doctor:id,name', 'queueTicket:id,appointment_id,code,status']);
    }

    /** O cancelamento preserva a consulta e seus registros de auditoria. */
    public function cancel(Request $request, Appointment $appointment)
    {
        $appointment = DB::transaction(function () use ($request, $appointment) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ($appointment->status === 'cancelled') return $appointment;
            return $this->requestCancellation($request, $appointment);
        }, 3);
        if ($appointment instanceof ApprovalRequest) return response()->json(['message' => 'Cancelamento enviado para aprovação.', 'approval_id' => $appointment->id], 202);
        return $appointment->load(['patient:id,name', 'doctor:id,name']);
    }

    private function requestCancellation(Request $request, Appointment $appointment): ApprovalRequest
    {
        if ($appointment->status === 'completed' || ClinicalNote::where('appointment_id', $appointment->id)->exists()) abort(409, 'Não é possível cancelar uma consulta concluída ou com evoluções registradas.');
        $ticket = QueueTicket::where('appointment_id', $appointment->id)->lockForUpdate()->first();
        if ($ticket && $ticket->status !== 'waiting') abort(409, 'Não é possível cancelar uma consulta cuja senha já foi chamada ou encerrada.');
        $charge = DB::table('appointment_charges')->where('appointment_id', $appointment->id)->lockForUpdate()->first(['version', 'status', 'amount_cents']);
        return ApprovalService::request($request->user(), 'appointment_cancel', $appointment->id, ['before' => ApprovalService::appointmentSnapshot($appointment), 'charge_version' => $charge === null ? null : (int) $charge->version, 'charge_status' => $charge?->status, 'charge_amount_cents' => $charge === null ? null : (int) $charge->amount_cents, 'ticket' => $ticket?->only('id', 'code', 'status', 'queue_date')]);
    }

    private function validateAppointment(Request $request): array
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')],
            'doctor_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'status' => ['required', Rule::in(['scheduled', 'confirmed', 'rescheduled', 'no_show', 'not_attended', 'arrived', 'completed', 'cancelled'])],
            'procedure_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'expected' => ['sometimes', 'array:patient_id,doctor_id,starts_at,ends_at,status'],
            'expected.patient_id' => ['required_with:expected', 'integer'],
            'expected.doctor_id' => ['required_with:expected', 'integer'],
            'expected.starts_at' => ['required_with:expected', 'date_format:Y-m-d\TH:i'],
            'expected.ends_at' => ['required_with:expected', 'date_format:Y-m-d\TH:i'],
            'expected.status' => ['required_with:expected', Rule::in(['scheduled', 'confirmed', 'rescheduled', 'no_show', 'not_attended', 'arrived', 'completed', 'cancelled'])],
        ], ['ends_at.after' => 'O fim deve ser posterior ao início.']);
        $data['starts_at'] = str_replace('T', ' ', $data['starts_at']).':00';
        $data['ends_at'] = str_replace('T', ' ', $data['ends_at']).':00';
        return $data;
    }

    private function lockDoctors(array $ids): void
    {
        User::whereIn('id', array_unique($ids))->orderBy('id')->lockForUpdate()->get();
    }

    private function assertDoctorAndAvailability(array $data, ?Appointment $appointment = null, bool $requireActive = true): void
    {
        $doctor = User::findOrFail($data['doctor_id']);
        if ($requireActive && ($doctor->role !== 'medico' || ! $doctor->is_active)) {
            throw ValidationException::withMessages(['doctor_id' => 'Selecione um médico ativo.']);
        }
        if (in_array($data['status'], ['cancelled', 'no_show', 'not_attended'], true)) return;
        $conflict = Appointment::where('doctor_id', $data['doctor_id'])->whereNotIn('status', ['cancelled', 'no_show', 'not_attended'])
            ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])
            ->when($appointment, fn ($query) => $query->where('id', '!=', $appointment->id))->exists();
        if ($conflict) throw ValidationException::withMessages(['starts_at' => 'O médico já possui uma consulta nesse horário.']);
    }

    private function audit(Request $request, Appointment $appointment, string $action): void
    {
        DB::table('appointment_audit_logs')->insert(['user_id' => $request->user()->id, 'appointment_id' => $appointment->id, 'action' => $action, 'created_at' => now()]);
    }
}
