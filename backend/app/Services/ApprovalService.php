<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentCharge;
use App\Models\ApprovalRequest;
use App\Models\ClinicalNote;
use App\Models\ClinicSetting;
use App\Models\Patient;
use App\Models\QueueTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ApprovalService
{
    public static function request(User $user, string $kind, int $subjectId, array $details): ApprovalRequest
    {
        return ApprovalRequest::create(['requester_id' => $user->id, 'sector' => $user->role, 'kind' => $kind, 'subject_id' => $subjectId, 'details' => $details, 'status' => 'pending']);
    }

    public static function appointmentSnapshot(Appointment $appointment): array
    {
        return $appointment->only('patient_id', 'doctor_id', 'starts_at', 'ends_at', 'status', 'procedure_name');
    }

    public static function decide(User $manager, int $id, bool $approve): ApprovalRequest
    {
        return DB::transaction(function () use ($manager, $id, $approve) {
            $manager = User::whereKey($manager->id)->lockForUpdate()->firstOrFail();
            $request = ApprovalRequest::whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($manager->is_active && $manager->is_sector_manager && $manager->role === $request->sector && $manager->id !== $request->requester_id, 403, 'Somente outro responsável ativo do mesmo setor pode decidir.');
            if ($request->status !== 'pending') abort(409, 'Esta solicitação já foi decidida.');
            if ($approve) {
                $requester = User::whereKey($request->requester_id)->lockForUpdate()->first();
                if (! $requester || ! $requester->is_active || $requester->role !== $request->sector) abort(409, 'O solicitante não está mais ativo no setor. Rejeite esta solicitação.');
                self::apply($request, $manager);
            }
            $request->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $manager->id, 'decided_at' => now()]);
            return $request;
        }, 3);
    }

    private static function apply(ApprovalRequest $request, User $manager): void
    {
        $details = $request->details;
        if ($request->kind === 'clinic_settings') {
            $settings = ClinicSetting::whereKey($request->subject_id)->lockForUpdate()->first();
            if (! $settings || $settings->version !== $details['version'] || $settings->only(ClinicSetting::FIELDS) !== $details['before']) abort(409, 'As configurações mudaram desde a solicitação. Rejeite e solicite novamente.');
            $settings->update([...$details['after'], 'version' => $settings->version + 1]);
            DB::table('clinic_settings_audit_logs')->insert(['user_id' => $manager->id, 'approval_request_id' => $request->id, 'version' => $settings->version, 'created_at' => now()]);
            return;
        }
        if ($request->kind === 'user_security') {
            abort_if((int) $request->subject_id === $manager->id, 403, 'Não é possível aprovar alterações na própria conta.');
            $target = User::whereKey($request->subject_id)->lockForUpdate()->first();
            if (! $target || $target->only(array_keys($details['before'])) !== $details['before']) abort(409, 'A conta mudou desde a solicitação. Rejeite e solicite novamente.');
            if (User::where('id', '!=', $target->id)->where('email', $details['after']['email'])->exists()) abort(409, 'O e-mail já está em outra conta.');
            $target->forceFill($details['after'])->save();
            $target->tokens()->delete();
            DB::table('user_security_audit_logs')->insert(['actor_id' => $manager->id, 'target_id' => $target->id, 'action' => 'approved_update', 'created_at' => now()]);
            return;
        }
        if ($request->kind === 'patient_delete') {
            $patient = Patient::whereKey($request->subject_id)->lockForUpdate()->first();
            if (! $patient || $patient->getAttributes() !== $details['before'] || DB::table('appointments')->where('patient_id', $request->subject_id)->exists()) abort(409, 'O cadastro mudou ou possui consultas vinculadas. Rejeite e solicite novamente.');
            DB::table('patient_audit_logs')->insert(['user_id' => $manager->id, 'patient_id' => $patient->id, 'action' => 'deleted', 'created_at' => now()]);
            $patient->delete();
            return;
        }
        if ($request->kind === 'patient_identity') {
            $patient = Patient::whereKey($request->subject_id)->lockForUpdate()->first();
            if (! $patient || $patient->only(array_keys($details['before'])) !== $details['before']) abort(409, 'O cadastro mudou desde a solicitação. Rejeite e solicite novamente.');
            if (isset($details['after']['cpf']) && Patient::where('id', '!=', $patient->id)->whereRaw("REPLACE(REPLACE(cpf, '.', ''), '-', '') = ?", [$details['after']['cpf']])->exists()) abort(409, 'O CPF já está em outro cadastro.');
            $patient->update($details['after']);
            DB::table('patient_audit_logs')->insert(['user_id' => $manager->id, 'patient_id' => $patient->id, 'action' => 'approved_update', 'created_at' => now()]);
            return;
        }
        if ($request->kind === 'appointment_cancel') {
            $appointment = Appointment::whereKey($request->subject_id)->lockForUpdate()->first();
            if (! $appointment || self::appointmentSnapshot($appointment) !== $details['before'] || $appointment->status === 'completed' || ClinicalNote::where('appointment_id', $appointment->id)->exists()) abort(409, 'A consulta mudou ou não pode ser cancelada. Rejeite e solicite novamente.');
            $chargeVersion = AppointmentCharge::where('appointment_id', $appointment->id)->lockForUpdate()->value('version');
            if (($chargeVersion === null ? null : (int) $chargeVersion) !== $details['charge_version']) abort(409, 'O pagamento mudou desde a solicitação. Rejeite e solicite novamente.');
            $ticket = QueueTicket::where('appointment_id', $appointment->id)->lockForUpdate()->first();
            if (($ticket?->only('id', 'code', 'status', 'queue_date')) !== ($details['ticket'] ?? null)) abort(409, 'A senha mudou desde a solicitação. Rejeite e solicite novamente.');
            if ($ticket && $ticket->status !== 'waiting') abort(409, 'A senha já foi chamada; não é possível cancelar por esta solicitação.');
            if ($ticket) {
                $ticket->update(['status' => 'cancelled']);
                DB::table('queue_ticket_audit_logs')->insert(['queue_ticket_id' => $ticket->id, 'user_id' => $manager->id, 'action' => 'cancelled', 'created_at' => now()]);
            }
            $appointment->update(['status' => 'cancelled']);
            DB::table('appointment_audit_logs')->insert(['user_id' => $manager->id, 'appointment_id' => $appointment->id, 'action' => 'cancelled', 'created_at' => now()]);
            return;
        }
        if ($request->kind === 'appointment_assignment') {
            $appointment = Appointment::whereKey($request->subject_id)->lockForUpdate()->first();
            if (! $appointment || self::appointmentSnapshot($appointment) !== $details['before'] || ClinicalNote::where('appointment_id', $request->subject_id)->exists() || QueueTicket::where('appointment_id', $request->subject_id)->exists()) abort(409, 'A consulta mudou ou possui evoluções ou senha. Rejeite e solicite novamente.');
            User::whereIn('id', array_unique([$appointment->doctor_id, $details['doctor_id']]))->orderBy('id')->lockForUpdate()->get();
            $version = AppointmentCharge::where('appointment_id', $appointment->id)->lockForUpdate()->value('version');
            if (($version === null ? null : (int) $version) !== $details['charge_version']) abort(409, 'A cobrança mudou desde a solicitação.');
            if ((int) $appointment->patient_id !== $details['patient_id'] && $version !== null) abort(409, 'Uma cobrança impede trocar o paciente.');
            $doctor = User::find($details['doctor_id']);
            if (! $doctor || ! $doctor->is_active || $doctor->role !== 'medico' || ! Patient::whereKey($details['patient_id'])->exists()) abort(409, 'Médico ou paciente indisponível.');
            $conflict = Appointment::where('doctor_id', $details['doctor_id'])->where('id', '!=', $appointment->id)->whereNotIn('status', ['cancelled', 'no_show', 'not_attended'])->where('starts_at', '<', $appointment->ends_at)->where('ends_at', '>', $appointment->starts_at)->exists();
            if ($appointment->status !== 'cancelled' && $conflict) abort(409, 'O médico já possui uma consulta neste horário.');
            $appointment->update(['patient_id' => $details['patient_id'], 'doctor_id' => $details['doctor_id']]);
            DB::table('appointment_audit_logs')->insert(['user_id' => $manager->id, 'appointment_id' => $appointment->id, 'action' => 'approved_assignment', 'created_at' => now()]);
            return;
        }
        if (in_array($request->kind, ['charge_amount', 'payment_method'], true)) {
            $appointment = Appointment::whereKey($request->subject_id)->lockForUpdate()->first();
            $charge = AppointmentCharge::where('appointment_id', $request->subject_id)->lockForUpdate()->first();
            if (! $appointment || ! $charge || $charge->version !== $details['version'] || (int) $appointment->patient_id !== $details['patient_id']) abort(409, 'A cobrança mudou desde a solicitação. Rejeite e solicite novamente.');
            $previousAmount = $charge->amount_cents;
            $previousMethod = $charge->payment_method;
            if ($request->kind === 'charge_amount') {
                if ($charge->status !== 'pending' || $appointment->status === 'cancelled') abort(409, 'A cobrança não está mais pendente.');
                $charge->update(['amount_cents' => $details['amount_cents'], 'version' => $charge->version + 1]);
            } else {
                if ($charge->status !== 'paid') abort(409, 'O pagamento não está confirmado.');
                $charge->update(['payment_method' => $details['payment_method'], 'version' => $charge->version + 1]);
            }
            DB::table('appointment_charge_audit_logs')->insert(['appointment_charge_id' => $charge->id, 'user_id' => $manager->id, 'action' => $request->kind === 'charge_amount' ? 'approved_amount' : 'approved_method', 'previous_amount_cents' => $previousAmount, 'amount_cents' => $charge->amount_cents, 'previous_payment_method' => $previousMethod, 'payment_method' => $charge->payment_method, 'created_at' => now()]);
            return;
        }
        abort(409, 'Tipo de solicitação não suportado.');
    }
}
