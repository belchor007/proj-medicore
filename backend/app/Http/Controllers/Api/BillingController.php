<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentCharge;
use App\Models\ApprovalRequest;
use App\Services\ApprovalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    private const PAYMENT_METHODS = ['pix', 'credit_card', 'debit_card', 'cash', 'bank_transfer', 'bank_slip', 'other'];

    public function receptionAppointments(Request $request)
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $data['date'], 'America/Sao_Paulo');
        $items = Appointment::with(['patient:id,name,phone', 'doctor:id,name', 'charge:id,appointment_id,amount_cents,status,version,paid_at,payment_method', 'queueTicket:id,appointment_id,code,status,category,queue_date'])
            ->where('starts_at', '>=', $day->format('Y-m-d H:i:s'))->where('starts_at', '<', $day->addDay()->format('Y-m-d H:i:s'))
            ->orderBy('starts_at')->orderBy('id')->get();
        return response()->json($items)->header('Cache-Control', 'no-store');
    }

    public function dashboard(Request $request)
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'page' => ['nullable', 'integer', 'min:1']]);
        $start = CarbonImmutable::createFromFormat('!Y-m', $data['month'], 'America/Sao_Paulo');
        $query = DB::table('appointments as a')->leftJoin('appointment_charges as c', 'c.appointment_id', '=', 'a.id')
            ->join('patients as p', 'p.id', '=', 'a.patient_id')->join('users as d', 'd.id', '=', 'a.doctor_id')
            ->where('a.starts_at', '>=', $start->format('Y-m-d H:i:s'))->where('a.starts_at', '<', $start->addMonth()->format('Y-m-d H:i:s'))
            ->where(fn ($q) => $q->where('a.status', '!=', 'cancelled')->orWhere('c.status', 'paid'));
        $totals = (clone $query)->selectRaw("COALESCE(SUM(CASE WHEN c.status = 'paid' THEN c.amount_cents ELSE 0 END), 0) AS paid_cents, COALESCE(SUM(CASE WHEN c.status = 'pending' AND a.status != 'cancelled' THEN c.amount_cents ELSE 0 END), 0) AS pending_cents, SUM(CASE WHEN c.id IS NULL AND a.status != 'cancelled' THEN 1 ELSE 0 END) AS unpriced_count")->first();
        $items = $query->select('a.id', 'a.starts_at', 'a.status as appointment_status', 'a.procedure_name', 'p.name as patient_name', 'd.name as doctor_name', 'c.amount_cents', 'c.status as payment_status', 'c.paid_at', 'c.payment_method', 'c.version as charge_version')
            ->orderByDesc('a.starts_at')->orderByDesc('a.id')->paginate(20);
        return response()->json(['summary' => ['paid_cents' => (int) $totals->paid_cents, 'pending_cents' => (int) $totals->pending_cents, 'unpriced_count' => (int) $totals->unpriced_count], 'appointments' => $items])->header('Cache-Control', 'no-store');
    }

    public function saveCharge(Request $request, Appointment $appointment)
    {
        $data = $request->validate(['amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'], 'expected_version' => ['present', 'nullable', 'integer', 'min:1']]);
        $charge = DB::transaction(function () use ($request, $appointment, $data) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ($appointment->status === 'cancelled') abort(409, 'Não é possível registrar valor em consulta cancelada.');
            $charge = AppointmentCharge::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            if (($charge?->version) !== ($data['expected_version'] === null ? null : (int) $data['expected_version'])) abort(409, 'O valor foi alterado por outra pessoa. Atualize a tela e tente novamente.');
            if ($charge && $charge->status === 'paid') abort(409, 'Um pagamento confirmado não pode ser alterado nesta versão.');
            $previous = $charge?->amount_cents;
            if ($charge) {
                if ($charge->amount_cents === (int) $data['amount_cents']) return $charge;
                return ApprovalService::request($request->user(), 'charge_amount', $appointment->id, ['patient_id' => (int) $appointment->patient_id, 'version' => $charge->version, 'before_cents' => $charge->amount_cents, 'amount_cents' => (int) $data['amount_cents']]);
            } else {
                $charge = AppointmentCharge::create(['appointment_id' => $appointment->id, 'amount_cents' => $data['amount_cents'], 'status' => 'pending', 'version' => 1]);
            }
            $this->audit($request, $charge, $previous === null ? 'created' : 'updated', $previous);
            return $charge;
        }, 3);
        if ($charge instanceof ApprovalRequest) return response()->json(['message' => 'Alteração de valor enviada para aprovação.', 'approval_id' => $charge->id], 202)->header('Cache-Control', 'no-store');
        return response()->json($charge)->header('Cache-Control', 'no-store');
    }

    public function confirm(Request $request, Appointment $appointment)
    {
        $data = $request->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::in(self::PAYMENT_METHODS)],
        ], [
            'payment_method.required' => 'Selecione a forma de pagamento.',
            'payment_method.in' => 'Selecione uma forma de pagamento válida.',
        ]);
        $charge = DB::transaction(function () use ($request, $appointment, $data) {
            $appointment = Appointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();
            if ($appointment->status === 'cancelled') abort(409, 'Não é possível confirmar pagamento de consulta cancelada.');
            $charge = AppointmentCharge::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            if (! $charge || $charge->version !== (int) $data['expected_version'] || $charge->status !== 'pending') abort(409, 'O pagamento foi alterado ou já confirmado. Atualize a tela.');
            $charge->update(['status' => 'paid', 'paid_at' => now(), 'paid_by' => $request->user()->id, 'payment_method' => $data['payment_method'], 'version' => $charge->version + 1]);
            $this->audit($request, $charge, 'paid', null);
            return $charge;
        }, 3);
        return response()->json($charge)->header('Cache-Control', 'no-store');
    }

    private function audit(Request $request, AppointmentCharge $charge, string $action, ?int $previous): void
    {
        DB::table('appointment_charge_audit_logs')->insert(['appointment_charge_id' => $charge->id, 'user_id' => $request->user()->id, 'action' => $action, 'previous_amount_cents' => $previous, 'amount_cents' => $charge->amount_cents, 'payment_method' => $action === 'paid' ? $charge->payment_method : null, 'created_at' => now()]);
    }
}
