<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\User;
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
        $query = Appointment::with(['patient:id,name', 'doctor:id,name'])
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
            $this->lockDoctors([$appointment->doctor_id, $data['doctor_id']]);
            $scheduleChanged = (int) $appointment->doctor_id !== (int) $data['doctor_id'] || $appointment->starts_at !== $data['starts_at'] || $appointment->ends_at !== $data['ends_at'];
            $this->assertDoctorAndAvailability($data, $appointment, $scheduleChanged || $appointment->status === 'cancelled' && $data['status'] !== 'cancelled');
            $appointment->update($data);
            $this->audit($request, $appointment, 'updated');
            return $appointment;
        }, 3);
        return $appointment->load(['patient:id,name', 'doctor:id,name']);
    }

    public function checkIn(Request $request, Appointment $appointment)
    {
        $appointment = DB::transaction(function () use ($appointment, $request) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if (substr($appointment->starts_at, 0, 10) !== now('America/Sao_Paulo')->toDateString()) {
                abort(409, 'O check-in só pode ser feito no dia da consulta.');
            }
            if ($appointment->status === 'arrived') return $appointment;
            if (! in_array($appointment->status, ['scheduled', 'confirmed'], true)) {
                abort(409, 'A chegada só pode ser registrada para consultas agendadas ou confirmadas.');
            }
            $appointment->update(['status' => 'arrived']);
            $this->audit($request, $appointment, 'checked_in');
            return $appointment;
        }, 3);
        return $appointment->load(['patient:id,name', 'doctor:id,name']);
    }

    /** O cancelamento preserva a consulta e seus registros de auditoria. */
    public function cancel(Request $request, Appointment $appointment)
    {
        $appointment = DB::transaction(function () use ($request, $appointment) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ($appointment->status === 'cancelled') return $appointment;
            if ($appointment->status === 'completed' || ClinicalNote::where('appointment_id', $appointment->id)->exists()) {
                abort(409, 'Não é possível cancelar uma consulta concluída ou com evoluções registradas.');
            }
            $appointment->update(['status' => 'cancelled']);
            $this->audit($request, $appointment, 'cancelled');
            return $appointment;
        }, 3);
        return $appointment->load(['patient:id,name', 'doctor:id,name']);
    }

    private function validateAppointment(Request $request): array
    {
        $data = $request->validate([
            'patient_id' => ['required', 'integer', Rule::exists('patients', 'id')],
            'doctor_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:starts_at'],
            'status' => ['required', Rule::in(['scheduled', 'confirmed', 'arrived', 'completed', 'cancelled'])],
            'expected' => ['sometimes', 'array:patient_id,doctor_id,starts_at,ends_at,status'],
            'expected.patient_id' => ['required_with:expected', 'integer'],
            'expected.doctor_id' => ['required_with:expected', 'integer'],
            'expected.starts_at' => ['required_with:expected', 'date_format:Y-m-d\TH:i'],
            'expected.ends_at' => ['required_with:expected', 'date_format:Y-m-d\TH:i'],
            'expected.status' => ['required_with:expected', Rule::in(['scheduled', 'confirmed', 'arrived', 'completed', 'cancelled'])],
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
        if ($data['status'] === 'cancelled') return;
        $conflict = Appointment::where('doctor_id', $data['doctor_id'])->where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])
            ->when($appointment, fn ($query) => $query->where('id', '!=', $appointment->id))->exists();
        if ($conflict) throw ValidationException::withMessages(['starts_at' => 'O médico já possui uma consulta nesse horário.']);
    }

    private function audit(Request $request, Appointment $appointment, string $action): void
    {
        DB::table('appointment_audit_logs')->insert(['user_id' => $request->user()->id, 'appointment_id' => $appointment->id, 'action' => $action, 'created_at' => now()]);
    }
}
