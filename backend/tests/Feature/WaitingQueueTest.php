<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WaitingQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2027-01-12 12:00:00', 'UTC'));
    }

    private function user(string $role, bool $manager = false): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_sector_manager' => $manager])->save();
        return $user->fresh();
    }

    private function appointment(User $doctor, string $name, string $status = 'scheduled'): Appointment
    {
        $patient = Patient::create(['name' => $name, 'cpf' => fake()->unique()->numerify('###########')]);
        return Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'starts_at' => '2027-01-12 08:00:00', 'ends_at' => '2027-01-12 08:30:00', 'status' => $status, 'procedure_name' => 'Exame fictício']);
    }

    public function test_priority_clinician_separation_completion_and_public_privacy(): void
    {
        $doctor = $this->user('medico');
        $otherDoctor = $this->user('medico');
        $reception = $this->user('recepcao');
        $ordered = [];
        foreach (['normal', 'orthopedics', 'intermediate', 'preferential', 'emergency'] as $category) {
            $appointment = $this->appointment($doctor, 'Paciente '.$category);
            $result = $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => $category])->assertOk();
            $ordered[$category] = ['appointment' => $appointment, 'code' => $result->json('queue_ticket.code')];
        }
        $other = $this->appointment($otherDoctor, 'Paciente outro médico');
        $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$other->id.'/check-in', ['category' => 'emergency'])->assertOk();
        $this->actingAs($doctor, 'sanctum')->getJson('/api/queue/doctor')->assertOk()->assertJsonPath('waiting_count', 5)->assertJsonPath('emergency_waiting_count', 1)->assertJsonPath('active', null);
        foreach (['emergency', 'preferential', 'intermediate', 'orthopedics', 'normal'] as $category) {
            $appointment = $ordered[$category]['appointment'];
            $this->postJson('/api/queue/doctor/call-next')->assertOk()->assertJsonPath('code', $ordered[$category]['code'])->assertJsonPath('patient_name', 'Paciente '.$category)->assertJsonPath('procedure_name', 'Exame fictício');
            $this->postJson('/api/queue/doctor/call-next')->assertStatus(409);
            $this->getJson('/api/appointments/'.$appointment->id.'/clinical-notes')->assertOk()->assertJsonPath('appointment.queueTicket.code', $ordered[$category]['code']);
            $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertStatus(409);
            $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Evolução fictícia'])->assertCreated();
            $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertOk();
        }
        $this->postJson('/api/queue/doctor/call-next')->assertStatus(409);
        $this->actingAs($reception, 'sanctum')->getJson('/api/queue/display')->assertOk()->assertJsonPath('tickets.0.code', $ordered['normal']['code'])->assertJsonMissingPath('tickets.0.patient_name')->assertJsonMissingPath('tickets.0.category')->assertJsonMissingPath('tickets.0.appointment_id')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/queue/doctor')->assertForbidden();
        $this->actingAs($otherDoctor, 'sanctum')->getJson('/api/queue/display')->assertForbidden();
        $this->postJson('/api/queue/doctor/call-next')->assertOk()->assertJsonPath('patient_name', 'Paciente outro médico');
    }

    public function test_queued_patient_cannot_be_treated_before_call_or_changed_after_check_in(): void
    {
        $doctor = $this->user('medico');
        $reception = $this->user('recepcao');
        $appointment = $this->appointment($doctor, 'Paciente fictício');
        $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk();
        $this->putJson('/api/appointments/'.$appointment->id, ['patient_id' => $appointment->patient_id, 'doctor_id' => $doctor->id, 'starts_at' => '2027-01-12T10:00', 'ends_at' => '2027-01-12T10:30', 'status' => 'arrived'])->assertStatus(409);
        $this->actingAs($doctor, 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Teste'])->assertStatus(409);
        $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertStatus(409);
    }

    public function test_no_show_can_be_marked_after_appointment_and_late_patient_can_check_in(): void
    {
        $doctor = $this->user('medico');
        $reception = $this->user('recepcao');
        $appointment = $this->appointment($doctor, 'Paciente fictício');
        $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/no-show')->assertOk()->assertJsonPath('status', 'no_show');
        $this->postJson('/api/appointments/'.$appointment->id.'/no-show')->assertOk();
        $this->assertDatabaseHas('appointment_audit_logs', ['appointment_id' => $appointment->id, 'action' => 'no_show']);
        $this->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk()->assertJsonPath('status', 'arrived')->assertJsonPath('queue_ticket.code', 'A-0001');
    }

    public function test_rescheduling_sets_status_and_future_no_show_is_rejected(): void
    {
        $doctor = $this->user('medico');
        $appointment = $this->appointment($doctor, 'Paciente fictício');
        $this->actingAs($this->user('recepcao'), 'sanctum');
        $this->putJson('/api/appointments/'.$appointment->id, ['patient_id' => $appointment->patient_id, 'doctor_id' => $doctor->id, 'starts_at' => '2027-01-13T10:00', 'ends_at' => '2027-01-13T10:30', 'status' => 'scheduled'])->assertOk()->assertJsonPath('status', 'rescheduled');
        $this->postJson('/api/appointments/'.$appointment->id.'/no-show')->assertStatus(409);
    }

    public function test_approved_cancellation_removes_waiting_ticket_but_cannot_cancel_called_one(): void
    {
        $doctor = $this->user('medico');
        $reception = $this->user('recepcao');
        $manager = $this->user('recepcao', true);
        $appointment = $this->appointment($doctor, 'Paciente fictício');
        $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk();
        $id = $this->patchJson('/api/appointments/'.$appointment->id.'/cancel')->assertAccepted()->json('approval_id');
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->assertDatabaseHas('queue_tickets', ['appointment_id' => $appointment->id, 'status' => 'cancelled']);
        $other = $this->appointment($doctor, 'Outro paciente');
        $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$other->id.'/check-in', ['category' => 'normal'])->assertOk();
        $id = $this->patchJson('/api/appointments/'.$other->id.'/cancel')->assertAccepted()->json('approval_id');
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertStatus(409);
        $this->assertDatabaseHas('queue_tickets', ['appointment_id' => $other->id, 'status' => 'called']);
    }

    public function test_called_patient_may_be_marked_absent_only_after_ten_minutes_with_private_observation(): void
    {
        $doctor = $this->user('medico');
        $reception = $this->user('recepcao');
        $first = $this->appointment($doctor, 'Paciente fictício');
        $second = $this->appointment($doctor, 'Outro paciente');
        $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$first->id.'/check-in', ['category' => 'normal'])->assertOk();
        $this->postJson('/api/appointments/'.$second->id.'/check-in', ['category' => 'normal'])->assertOk();
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk()->assertJsonPath('appointment_id', $first->id)->assertJsonPath('call_version', 1)->assertJsonPath('close_after_seconds', 600);
        $payload = ['appointment_id' => $first->id, 'call_version' => 1, 'outcome' => 'no_show', 'observation' => 'Paciente chamado e não compareceu'];
        $this->postJson('/api/queue/doctor/close-without-attendance', [...$payload, 'observation' => ''])->assertUnprocessable()->assertJsonValidationErrors('observation');
        $this->postJson('/api/queue/doctor/close-without-attendance', $payload)->assertStatus(409);
        $this->travel(9)->minutes();
        $this->travel(59)->seconds();
        $this->postJson('/api/queue/doctor/close-without-attendance', $payload)->assertStatus(409);
        $this->travel(1)->seconds();
        $this->postJson('/api/queue/doctor/close-without-attendance', [...$payload, 'call_version' => 2])->assertStatus(409);
        $this->postJson('/api/queue/doctor/close-without-attendance', $payload)->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $first->id, 'status' => 'no_show']);
        $this->assertDatabaseHas('queue_tickets', ['appointment_id' => $first->id, 'status' => 'no_show']);
        $raw = \Illuminate\Support\Facades\DB::table('queue_ticket_outcomes')->value('observation');
        $this->assertStringNotContainsString('Paciente chamado e não compareceu', $raw);
        $this->getJson('/api/appointments/'.$first->id.'/clinical-notes')->assertOk()->assertJsonPath('queue_outcomes.0.observation', 'Paciente chamado e não compareceu');
        $this->actingAs($reception, 'sanctum')->getJson('/api/queue/display')->assertOk()->assertJsonCount(0, 'tickets');
        $this->postJson('/api/appointments/'.$first->id.'/check-in', ['category' => 'normal'])->assertOk()->assertJsonPath('queue_ticket.code', 'A-0001')->assertJsonPath('queue_ticket.status', 'waiting');
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk()->assertJsonPath('appointment_id', $second->id);
        $this->postJson('/api/appointments/'.$second->id.'/clinical-notes', ['content' => 'Evolução fictícia'])->assertCreated();
        $this->postJson('/api/appointments/'.$second->id.'/complete')->assertOk();
        $this->postJson('/api/queue/doctor/call-next')->assertOk()->assertJsonPath('appointment_id', $first->id)->assertJsonPath('call_version', 2);
        $this->travel(10)->minutes();
        $this->postJson('/api/queue/doctor/close-without-attendance', $payload)->assertStatus(409);
        $this->actingAs($reception, 'sanctum')->getJson('/api/queue/display')->assertOk()->assertJsonCount(2, 'tickets')->assertJsonPath('tickets.0.code', 'A-0001');
    }

    public function test_call_with_clinical_note_must_be_completed_normally(): void
    {
        $doctor = $this->user('medico');
        $appointment = $this->appointment($doctor, 'Paciente fictício');
        $this->actingAs($this->user('recepcao'), 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk();
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk();
        $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Evolução fictícia'])->assertCreated();
        $this->travel(10)->minutes();
        $this->postJson('/api/queue/doctor/close-without-attendance', ['appointment_id' => $appointment->id, 'call_version' => 1, 'outcome' => 'other', 'observation' => 'Observação fictícia'])->assertStatus(409);
        $this->assertDatabaseCount('queue_ticket_outcomes', 0);
        $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertOk();
    }

    public function test_other_outcome_is_not_misrepresented_as_absence(): void
    {
        $doctor = $this->user('medico');
        $appointment = $this->appointment($doctor, 'Paciente fictício');
        $this->actingAs($this->user('recepcao'), 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk();
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk();
        $this->travel(10)->minutes();
        $this->postJson('/api/queue/doctor/close-without-attendance', ['appointment_id' => $appointment->id, 'call_version' => 1, 'outcome' => 'other', 'observation' => 'Outro motivo fictício'])->assertOk();
        $this->assertDatabaseHas('appointments', ['id' => $appointment->id, 'status' => 'not_attended']);
        $this->getJson('/api/appointments/'.$appointment->id.'/clinical-notes')->assertOk()->assertJsonPath('queue_outcomes.0.outcome', 'other');
    }

    public function test_reissue_from_previous_day_requires_reception_and_preserves_queue_order_and_history(): void
    {
        $doctor = $this->user('medico');
        $reception = $this->user('recepcao');
        $old = $this->appointment($doctor, 'Paciente antigo');
        $this->actingAs($reception, 'sanctum')->postJson('/api/appointments/'.$old->id.'/check-in', ['category' => 'normal'])->assertOk()->assertJsonPath('queue_ticket.code', 'A-0001');
        $this->travel(1)->days();
        $new = $this->appointment($doctor, 'Paciente novo');
        $new->update(['starts_at' => '2027-01-13 08:00:00', 'ends_at' => '2027-01-13 08:30:00']);
        $this->postJson('/api/appointments/'.$new->id.'/check-in', ['category' => 'normal'])->assertOk()->assertJsonPath('queue_ticket.code', 'A-0001');
        $path = '/api/reception/appointments/'.$old->id.'/reissue-ticket';
        $this->actingAs($doctor, 'sanctum')->postJson($path)->assertForbidden();
        $this->actingAs($reception, 'sanctum')->postJson($path)->assertOk()->assertJsonPath('code', 'A-0002');
        $this->postJson($path)->assertStatus(409);
        $this->assertDatabaseHas('queue_ticket_audit_logs', ['action' => 'reissued', 'previous_code' => 'A-0001', 'previous_queue_date' => '2027-01-12']);
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk()->assertJsonPath('appointment_id', $new->id);
    }

    public function test_legacy_arrived_patient_without_ticket_can_receive_one_after_reception_confirmation(): void
    {
        $doctor = $this->user('medico');
        $legacy = $this->appointment($doctor, 'Paciente antigo', 'arrived');
        $this->travel(1)->days();
        $this->actingAs($this->user('recepcao'), 'sanctum')->postJson('/api/appointments/'.$legacy->id.'/check-in', ['category' => 'normal'])->assertOk()->assertJsonPath('queue_ticket.code', 'A-0001')->assertJsonPath('queue_ticket.queue_date', '2027-01-13');
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk()->assertJsonPath('appointment_id', $legacy->id);
    }
}
