<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Patient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\ApprovalRequest;
use App\Services\ApprovalService;

class PatientController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        $search = trim($data['search'] ?? '');
        $query = Patient::query();
        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search);
            $query->where(function ($query) use ($search, $digits) {
                $query->where('name', 'like', '%'.$search.'%');
                if ($digits !== '') {
                    $query->orWhereRaw("REPLACE(REPLACE(cpf, '.', ''), '-', '') LIKE ?", ['%'.$digits.'%']);
                }
            });
        }

        return response()->json($query->orderBy('name')->orderBy('id')->get());
    }

    public function store(Request $request)
    {
        $data = $this->validatePatient($request);
        $patient = DB::transaction(function () use ($data, $request) {
            $patient = Patient::create($data);
            $this->audit($request, $patient, 'created');
            return $patient;
        });
        return response()->json($patient, 201);
    }

    public function show(Patient $patient)
    {
        return response()->json($patient);
    }

    public function update(Request $request, Patient $patient)
    {
        $data = $this->validatePatient($request, $patient);
        $result = DB::transaction(function () use ($data, $patient, $request) {
            $patient = Patient::whereKey($patient->id)->lockForUpdate()->firstOrFail();
            $before = $patient->only(array_keys($data));
            foreach (['name', 'cpf', 'birth_date', 'phone', 'email', 'health_insurance', 'health_insurance_ans_id', 'health_insurance_number'] as $field) {
                if (array_key_exists($field, $data) && ($before[$field] ?? null) !== ($data[$field] ?? null)) {
                    return ApprovalService::request($request->user(), 'patient_identity', $patient->id, ['before' => $before, 'after' => $data]);
                }
            }
            $patient->update($data);
            $this->audit($request, $patient, 'updated');
            return $patient;
        }, 3);
        if ($result instanceof ApprovalRequest) return response()->json(['message' => 'Alteração enviada para aprovação; nenhum campo foi alterado ainda.', 'approval_id' => $result->id], 202);
        return response()->json($result);
    }

    public function destroy(Request $request, Patient $patient)
    {
        $approval = DB::transaction(function () use ($patient, $request) {
            $patient = Patient::whereKey($patient->id)->lockForUpdate()->firstOrFail();
            if (DB::table('appointments')->where('patient_id', $patient->id)->exists()) abort(409, 'Não é possível remover um paciente com consultas vinculadas.');
            return ApprovalService::request($request->user(), 'patient_delete', $patient->id, ['before' => $patient->getAttributes()]);
        }, 3);
        return response()->json(['message' => 'Exclusão enviada para aprovação; o cadastro ainda não foi removido.', 'approval_id' => $approval->id], 202);
    }

    private function validatePatient(Request $request, ?Patient $patient = null): array
    {
        $data = $request->validate([
            'name' => [$patient ? 'sometimes' : 'required', 'required', 'string', 'max:255'],
            'cpf' => ['bail', $patient ? 'sometimes' : 'required', 'required', 'string', 'regex:/^(?:\d{11}|\d{3}\.\d{3}\.\d{3}-\d{2})$/', function (string $attribute, mixed $value, Closure $fail) use ($patient) {
                $cpf = preg_replace('/\D/', '', $value);
                if (! $this->validCpf($cpf)) {
                    $fail('Informe um CPF válido.');
                    return;
                }
                $exists = Patient::query()->whereRaw("REPLACE(REPLACE(cpf, '.', ''), '-', '') = ?", [$cpf])
                    ->when($patient, fn ($query) => $query->where('id', '!=', $patient->id))->exists();
                if ($exists) $fail('Este CPF já está cadastrado.');
            }],
            'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'postal_code' => ['sometimes', 'nullable', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'address_number' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address_complement' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gender' => ['sometimes', 'nullable', 'string', 'max:100'],
            'health_insurance' => ['sometimes', 'nullable', 'string', 'max:255'],
            'health_insurance_ans_id' => ['sometimes', 'nullable', 'string', 'regex:/^\d{6}$/'],
            'health_insurance_number' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], [
            'name.required' => 'Informe o nome do paciente.',
            'cpf.required' => 'Informe o CPF do paciente.',
            'cpf.regex' => 'Informe o CPF com 11 dígitos ou no formato 000.000.000-00.',
            'birth_date.before_or_equal' => 'A data de nascimento não pode estar no futuro.',
            'email.email' => 'Informe um e-mail válido.',
            'postal_code.regex' => 'Informe um CEP válido com 8 dígitos.',
        ]);
        if (isset($data['cpf'])) $data['cpf'] = preg_replace('/\D/', '', $data['cpf']);
        if (isset($data['postal_code'])) $data['postal_code'] = str_replace('-', '', $data['postal_code']);
        return $data;
    }

    private function validCpf(string $cpf): bool
    {
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) return false;
        for ($length = 9; $length <= 10; $length++) {
            $sum = 0;
            for ($i = 0; $i < $length; $i++) $sum += (int) $cpf[$i] * ($length + 1 - $i);
            $digit = (10 * $sum) % 11;
            if (($digit === 10 ? 0 : $digit) !== (int) $cpf[$length]) return false;
        }
        return true;
    }

    private function audit(Request $request, Patient $patient, string $action): void
    {
        DB::table('patient_audit_logs')->insert([
            'user_id' => $request->user()->id, 'patient_id' => $patient->id,
            'action' => $action, 'created_at' => now(),
        ]);
    }
}
