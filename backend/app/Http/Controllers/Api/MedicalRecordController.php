<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\MedicalRecordEntry;
use App\Models\Patient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MedicalRecordController extends Controller
{
    private const CATEGORIES = ['history', 'allergies', 'medications', 'exams', 'plan', 'other'];

    public function index(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $doctorId = $request->user()->id;
        $patients = Patient::query()->where(function ($query) use ($doctorId) {
            $query->whereIn('id', Appointment::select('patient_id')->where('doctor_id', $doctorId)->where('status', '!=', 'cancelled'))
                ->orWhereIn('id', MedicalRecordEntry::select('patient_id')->where('doctor_id', $doctorId));
        });
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search);
            $patients->where(function ($query) use ($search, $digits) {
                $query->where('name', 'like', '%'.$search.'%');
                if ($digits !== '') $query->orWhereRaw("REPLACE(REPLACE(cpf, '.', ''), '-', '') LIKE ?", ['%'.$digits.'%']);
            });
        }
        return response()->json($patients->orderBy('name')->orderBy('id')->paginate(15, ['id', 'name', 'cpf', 'birth_date']))->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, Patient $patient)
    {
        $data = $request->validate(['entries_page' => ['nullable', 'integer', 'min:1'], 'notes_page' => ['nullable', 'integer', 'min:1']]);
        $doctorId = $request->user()->id;
        $result = DB::transaction(function () use ($patient, $doctorId, $data) {
            $this->authorizePatient($patient, $doctorId);
            $entries = MedicalRecordEntry::where('patient_id', $patient->id)->where('doctor_id', $doctorId)
                ->orderByDesc('created_at')->orderByDesc('id')->paginate(20, ['id', 'category', 'content', 'created_at'], 'entries_page', $data['entries_page'] ?? 1);
            $notes = ClinicalNote::join('appointments', 'clinical_notes.appointment_id', '=', 'appointments.id')
                ->where('appointments.patient_id', $patient->id)->where('appointments.doctor_id', $doctorId)->where('clinical_notes.doctor_id', $doctorId)
                ->orderByDesc('clinical_notes.created_at')->orderByDesc('clinical_notes.id')
                ->paginate(20, ['clinical_notes.id', 'clinical_notes.content', 'clinical_notes.created_at', 'appointments.id as appointment_id', 'appointments.starts_at'], 'notes_page', $data['notes_page'] ?? 1);
            $this->audit($patient->id, $doctorId, 'viewed');
            return ['patient' => $patient->only('id', 'name', 'birth_date'), 'entries' => $entries, 'notes' => $notes];
        }, 3);
        return response()->json($result)->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, Patient $patient)
    {
        $data = $request->validate([
            'category' => ['required', Rule::in(self::CATEGORIES)],
            'content' => ['required', 'string', 'max:10000'],
        ]);
        $entry = DB::transaction(function () use ($patient, $request, $data) {
            $doctorId = $request->user()->id;
            $this->authorizePatient($patient, $doctorId);
            $entry = MedicalRecordEntry::create(['patient_id' => $patient->id, 'doctor_id' => $doctorId, ...$data]);
            $this->audit($patient->id, $doctorId, 'created', $entry->id);
            return $entry;
        }, 3);
        return response()->json($entry->only('id', 'category', 'content', 'created_at'), 201)->header('Cache-Control', 'no-store');
    }

    private function authorizePatient(Patient $patient, int $doctorId): void
    {
        $appointment = Appointment::where('patient_id', $patient->id)->where('doctor_id', $doctorId)
            ->where('status', '!=', 'cancelled')->orderBy('id')->lockForUpdate()->first(['id']);
        if (! $appointment && ! MedicalRecordEntry::where('patient_id', $patient->id)->where('doctor_id', $doctorId)->exists()) {
            abort(404, 'Prontuário não encontrado.');
        }
    }

    private function audit(int $patientId, int $doctorId, string $action, ?int $entryId = null): void
    {
        DB::table('medical_record_audit_logs')->insert(['patient_id' => $patientId, 'doctor_id' => $doctorId, 'entry_id' => $entryId, 'action' => $action, 'created_at' => now()]);
    }
}
