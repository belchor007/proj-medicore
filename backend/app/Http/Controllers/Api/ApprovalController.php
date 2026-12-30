<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentCharge;
use App\Models\ApprovalRequest;
use App\Models\Patient;
use App\Models\User;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ApprovalController extends Controller
{
    private const PAYMENT_METHODS = ['pix', 'credit_card', 'debit_card', 'cash', 'bank_transfer', 'bank_slip', 'other'];

    public function index(Request $request)
    {
        $user = $request->user();
        $items = ApprovalRequest::where('sector', $user->role)->where(function ($query) use ($user) {
            if (! $user->is_sector_manager) $query->where('requester_id', $user->id);
        })->orderByDesc('id')->paginate(30);
        $names = User::whereIn('id', $items->getCollection()->pluck('requester_id')->merge($items->getCollection()->pluck('decided_by'))->filter()->unique())->pluck('name', 'id');
        $patientIds = []; $doctorIds = [];
        foreach ($items as $item) {
            $details = $item->details;
            if (in_array($item->kind, ['patient_identity', 'patient_delete'], true)) $patientIds[] = $item->subject_id;
            if (in_array($item->kind, ['appointment_cancel', 'appointment_assignment'], true)) {
                $patientIds[] = $details['before']['patient_id'];
                $doctorIds[] = $details['before']['doctor_id'];
                if ($item->kind === 'appointment_assignment') { $patientIds[] = $details['patient_id']; $doctorIds[] = $details['doctor_id']; }
            }
            if (in_array($item->kind, ['charge_amount', 'payment_method'], true)) $patientIds[] = $details['patient_id'];
        }
        $patientNames = Patient::whereIn('id', array_unique($patientIds))->pluck('name', 'id');
        $doctorNames = User::whereIn('id', array_unique($doctorIds))->pluck('name', 'id');
        $items->getCollection()->transform(function ($item) use ($names, $patientNames, $doctorNames) {
            $details = $this->visibleDetails($item);
            $patientId = in_array($item->kind, ['patient_identity', 'patient_delete'], true) ? $item->subject_id : ($details['before']['patient_id'] ?? $details['patient_id'] ?? null);
            return [
                'id' => $item->id, 'kind' => $item->kind, 'subject_id' => $item->subject_id, 'details' => $details,
                'patient_name' => $patientId ? ($patientNames[$patientId] ?? null) : null,
                'new_patient_name' => $item->kind === 'appointment_assignment' ? ($patientNames[$details['patient_id']] ?? null) : null,
                'doctor_name' => isset($details['before']['doctor_id']) ? ($doctorNames[$details['before']['doctor_id']] ?? null) : null,
                'new_doctor_name' => $item->kind === 'appointment_assignment' ? ($doctorNames[$details['doctor_id']] ?? null) : null,
                'status' => $item->status, 'requester_id' => $item->requester_id, 'requester_name' => $names[$item->requester_id] ?? 'Usuário',
                'decided_by_name' => $names[$item->decided_by] ?? null, 'created_at' => $item->created_at, 'decided_at' => $item->decided_at,
            ];
        });
        return response()->json($items)->header('Cache-Control', 'no-store');
    }

    private function visibleDetails(ApprovalRequest $item): array
    {
        $details = $item->details;
        if ($item->kind === 'patient_delete') return ['before' => ['name' => $details['before']['name']]];
        if ($item->kind === 'user_security') {
            $passwordChange = array_key_exists('password', $details['after']);
            unset($details['before']['password'], $details['after']['password']);
            $details['password_change'] = $passwordChange;
        }
        return $details;
    }

    public function paymentMethod(Request $request, Appointment $appointment)
    {
        abort_unless(in_array($request->user()->role, ['recepcao', 'financeiro'], true), 403);
        $data = $request->validate(['payment_method' => ['required', Rule::in(self::PAYMENT_METHODS)], 'expected_version' => ['required', 'integer', 'min:1']]);
        $approval = DB::transaction(function () use ($request, $appointment, $data) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            $charge = AppointmentCharge::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            if (! $charge || $charge->status !== 'paid' || $charge->version !== (int) $data['expected_version']) abort(409, 'O pagamento mudou ou não está confirmado. Atualize a tela.');
            if ($charge->payment_method === $data['payment_method']) abort(422, 'Selecione uma forma diferente da atual.');
            return ApprovalService::request($request->user(), 'payment_method', $appointment->id, ['patient_id' => (int) $appointment->patient_id, 'version' => $charge->version, 'before_method' => $charge->payment_method, 'payment_method' => $data['payment_method']]);
        }, 3);
        return response()->json(['message' => 'Solicitação enviada ao responsável do seu setor.', 'approval_id' => $approval->id], 202)->header('Cache-Control', 'no-store');
    }

    public function approve(Request $request, ApprovalRequest $approval)
    {
        return response()->json(['status' => ApprovalService::decide($request->user(), $approval->id, true)->status])->header('Cache-Control', 'no-store');
    }

    public function reject(Request $request, ApprovalRequest $approval)
    {
        return response()->json(['status' => ApprovalService::decide($request->user(), $approval->id, false)->status])->header('Cache-Control', 'no-store');
    }
}
