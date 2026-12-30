<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClinicalNotesTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    private function appointment(User $doctor, string $status = 'arrived'): Appointment
    {
        $patient = Patient::create(['name' => 'Paciente fictício', 'cpf' => '52998224725']);
        return Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'starts_at' => '2027-01-12 09:00:00', 'ends_at' => '2027-01-12 10:00:00', 'status' => $status]);
    }

    private function callPatient(Appointment $appointment, User $doctor): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2027-01-12 12:00:00', 'UTC'));
        $this->actingAs($this->role('recepcao'), 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/check-in', ['category' => 'normal'])->assertOk();
        $this->actingAs($doctor, 'sanctum')->postJson('/api/queue/doctor/call-next')->assertOk();
    }

    public function test_own_doctor_can_append_read_complete_and_add_a_correction(): void
    {
        $doctor = $this->role('medico');
        $appointment = $this->appointment($doctor);
        $this->actingAs($doctor, 'sanctum');
        $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertStatus(409);
        $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Teste'])->assertStatus(409);
        $this->callPatient($appointment, $doctor);
        $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Anotação clínica fictícia'])->assertCreated()->assertJsonPath('content', 'Anotação clínica fictícia')->assertHeader('Cache-Control', 'no-store, private');
        $raw = DB::table('clinical_notes')->where('appointment_id', $appointment->id)->value('content');
        $this->assertNotSame('Anotação clínica fictícia', $raw);
        $this->assertStringNotContainsString('Anotação clínica fictícia', $raw);
        $this->getJson('/api/appointments/'.$appointment->id.'/clinical-notes')->assertOk()->assertJsonPath('appointment.patient.name', 'Paciente fictício')->assertJsonPath('notes.0.content', 'Anotação clínica fictícia');
        $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertOk()->assertJsonPath('status', 'completed');
        $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertOk();
        $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Complementação fictícia'])->assertCreated();
        $this->getJson('/api/appointments/'.$appointment->id.'/clinical-notes')->assertJsonCount(2, 'notes');
        $this->assertDatabaseHas('appointment_audit_logs', ['appointment_id' => $appointment->id, 'user_id' => $doctor->id, 'action' => 'clinical_viewed']);
        $this->assertDatabaseHas('appointment_audit_logs', ['appointment_id' => $appointment->id, 'user_id' => $doctor->id, 'action' => 'clinical_added']);
        $this->assertSame(1, DB::table('appointment_audit_logs')->where('action', 'clinical_completed')->count());
    }

    public function test_other_roles_and_other_doctors_cannot_read_or_write(): void
    {
        $doctor = $this->role('medico');
        $appointment = $this->appointment($doctor);
        $this->getJson('/api/appointments/'.$appointment->id.'/clinical-notes')->assertUnauthorized();
        foreach (['medico', 'admin', 'recepcao', 'financeiro'] as $role) {
            $this->actingAs($this->role($role), 'sanctum');
            $this->getJson('/api/appointments/'.$appointment->id.'/clinical-notes')->assertForbidden();
            $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Teste'])->assertForbidden();
            $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertForbidden();
        }
        $this->assertDatabaseCount('clinical_notes', 0);
        $this->assertDatabaseCount('appointment_audit_logs', 0);
    }

    public function test_check_in_and_validation_are_required(): void
    {
        $doctor = $this->role('medico');
        $appointment = $this->appointment($doctor, 'scheduled');
        $this->actingAs($doctor, 'sanctum');
        $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Teste'])->assertStatus(409);
        $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertStatus(409);
        $appointment->update(['status' => 'arrived']);
        $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => '  '])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => str_repeat('a', 10001)])->assertUnprocessable()->assertJsonValidationErrors('content');
    }

    public function test_appointment_with_notes_cannot_be_reassigned_rescheduled_or_reopened(): void
    {
        $doctor = $this->role('medico');
        $appointment = $this->appointment($doctor);
        $this->callPatient($appointment, $doctor);
        $this->actingAs($doctor, 'sanctum')->postJson('/api/appointments/'.$appointment->id.'/clinical-notes', ['content' => 'Teste'])->assertCreated();
        $this->postJson('/api/appointments/'.$appointment->id.'/complete')->assertOk();
        $this->actingAs($this->role('admin'), 'sanctum');
        $data = ['patient_id' => $appointment->patient_id, 'doctor_id' => $doctor->id, 'starts_at' => '2027-01-12T09:00', 'ends_at' => '2027-01-12T10:00', 'status' => 'completed'];
        $this->putJson('/api/appointments/'.$appointment->id, [...$data, 'doctor_id' => $this->role('medico')->id])->assertStatus(409);
        $this->putJson('/api/appointments/'.$appointment->id, [...$data, 'starts_at' => '2027-01-12T09:30'])->assertStatus(409);
        $this->putJson('/api/appointments/'.$appointment->id, [...$data, 'status' => 'arrived'])->assertStatus(409);
    }
}
