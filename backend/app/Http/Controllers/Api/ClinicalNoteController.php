<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClinicalNoteController extends Controller
{
    public function index(Request $request, Appointment $appointment)
    {
        $data = DB::transaction(function () use ($request, $appointment) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeDoctor($request, $appointment);
            $appointment->load('patient:id,name');
            $notes = ClinicalNote::where('appointment_id', $appointment->id)->orderBy('created_at')->orderBy('id')->get(['id', 'doctor_id', 'content', 'created_at']);
            $this->audit($request, $appointment, 'clinical_viewed');
            return ['appointment' => $appointment->only('id', 'starts_at', 'ends_at', 'status', 'patient'), 'notes' => $notes];
        }, 3);
        return response()->json($data)->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Appointment $appointment)
    {
        $this->authorizeDoctor($request, $appointment);
        $data = $request->validate(['content' => ['required', 'string', 'max:10000']]);
        $note = DB::transaction(function () use ($request, $appointment, $data) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeDoctor($request, $appointment);
            if (! in_array($appointment->status, ['arrived', 'completed'], true)) abort(409, 'É necessário registrar a chegada do paciente antes de adicionar evoluções.');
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
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $this->authorizeDoctor($request, $appointment);
            if ($appointment->status === 'completed') return $appointment;
            if ($appointment->status !== 'arrived') abort(409, 'É necessário registrar a chegada do paciente antes de concluir.');
            if (! ClinicalNote::where('appointment_id', $appointment->id)->exists()) abort(409, 'Registre uma evolução antes de concluir o atendimento.');
            $appointment->update(['status' => 'completed']);
            $this->audit($request, $appointment, 'clinical_completed');
            return $appointment;
        }, 3);
        return response()->json(['status' => $appointment->status])->header('Cache-Control', 'no-store');
    }

    private function authorizeDoctor(Request $request, Appointment $appointment): void
    {
        abort_unless((int) $request->user()->id === (int) $appointment->doctor_id, 403);
    }

    private function audit(Request $request, Appointment $appointment, string $action): void
    {
        DB::table('appointment_audit_logs')->insert(['user_id' => $request->user()->id, 'appointment_id' => $appointment->id, 'action' => $action, 'created_at' => now()]);
    }
}
