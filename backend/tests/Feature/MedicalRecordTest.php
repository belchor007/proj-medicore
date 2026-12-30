<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\ClinicalNote;
use App\Models\MedicalRecordEntry;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MedicalRecordTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    private function patient(string $name = 'Paciente fictício', string $cpf = '52998224725'): Patient
    {
        return Patient::create(['name' => $name, 'cpf' => $cpf]);
    }

    private function appointment(Patient $patient, User $doctor, string $status = 'arrived'): Appointment
    {
        return Appointment::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'starts_at' => '2027-01-12 09:00:00', 'ends_at' => '2027-01-12 10:00:00', 'status' => $status]);
    }

    public function test_doctor_can_add_encrypted_record_and_access_it_with_audit(): void
    {
        $doctor = $this->role('medico');
        $patient = $this->patient();
        $this->appointment($patient, $doctor);
        $this->actingAs($doctor, 'sanctum');

        $response = $this->postJson('/api/medical-records/'.$patient->id.'/entries', ['category' => 'allergies', 'content' => 'Informação clínica fictícia']);
        $response->assertCreated()->assertJsonPath('content', 'Informação clínica fictícia')->assertHeader('Cache-Control', 'no-store, private');
        $raw = DB::table('medical_record_entries')->value('content');
        $this->assertStringNotContainsString('Informação clínica fictícia', $raw);
        $this->getJson('/api/medical-records/'.$patient->id)->assertOk()->assertJsonPath('entries.data.0.content', 'Informação clínica fictícia')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('medical_record_audit_logs', ['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'action' => 'created', 'entry_id' => $response->json('id')]);
        $this->assertDatabaseHas('medical_record_audit_logs', ['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'action' => 'viewed']);
        $this->assertStringNotContainsString('Informação clínica fictícia', json_encode(DB::table('medical_record_audit_logs')->get()));
        $this->putJson('/api/medical-records/'.$patient->id.'/entries/'.$response->json('id'), ['content' => 'Alterado'])->assertNotFound();
        $this->deleteJson('/api/medical-records/'.$patient->id.'/entries/'.$response->json('id'))->assertNotFound();
    }

    public function test_each_doctor_only_sees_their_own_records_and_clinical_notes(): void
    {
        $first = $this->role('medico');
        $second = $this->role('medico');
        $patient = $this->patient();
        $firstAppointment = $this->appointment($patient, $first);
        $secondAppointment = $this->appointment($patient, $second);
        foreach ([[$first, $firstAppointment, 'Primeiro'], [$second, $secondAppointment, 'Segundo']] as [$doctor, $appointment, $label]) {
            MedicalRecordEntry::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'category' => 'history', 'content' => 'Registro '.$label]);
            ClinicalNote::create(['appointment_id' => $appointment->id, 'doctor_id' => $doctor->id, 'content' => 'Evolução '.$label]);
        }
        $this->actingAs($first, 'sanctum')->getJson('/api/medical-records/'.$patient->id)
            ->assertOk()->assertJsonCount(1, 'entries.data')->assertJsonCount(1, 'notes.data')
            ->assertJsonPath('entries.data.0.content', 'Registro Primeiro')->assertJsonPath('notes.data.0.content', 'Evolução Primeiro')
            ->assertJsonMissing(['content' => 'Registro Segundo'])->assertJsonMissing(['content' => 'Evolução Segundo']);
        $this->actingAs($second, 'sanctum')->getJson('/api/medical-records/'.$patient->id)
            ->assertOk()->assertJsonPath('entries.data.0.content', 'Registro Segundo')->assertJsonPath('notes.data.0.content', 'Evolução Segundo');
    }

    public function test_access_requires_a_doctor_with_an_eligible_patient(): void
    {
        $doctor = $this->role('medico');
        $patient = $this->patient();
        $this->appointment($patient, $doctor);
        $this->getJson('/api/medical-records')->assertUnauthorized();
        $this->actingAs($this->role('medico'), 'sanctum');
        $this->getJson('/api/medical-records/'.$patient->id)->assertNotFound();
        $this->postJson('/api/medical-records/'.$patient->id.'/entries', ['category' => 'history', 'content' => 'Teste'])->assertNotFound();
        foreach (['admin', 'recepcao', 'financeiro'] as $role) {
            $this->actingAs($this->role($role), 'sanctum');
            $this->getJson('/api/medical-records')->assertForbidden();
            $this->getJson('/api/medical-records/'.$patient->id)->assertForbidden();
            $this->postJson('/api/medical-records/'.$patient->id.'/entries', ['category' => 'history', 'content' => 'Teste'])->assertForbidden();
        }
        $this->assertDatabaseCount('medical_record_entries', 0);
        $this->assertDatabaseCount('medical_record_audit_logs', 0);
    }

    public function test_patient_list_and_access_exclude_cancelled_only_appointments_but_preserve_existing_records(): void
    {
        $doctor = $this->role('medico');
        $patient = $this->patient();
        $cancelled = $this->patient('Outro paciente', '11144477735');
        $appointment = $this->appointment($patient, $doctor);
        $this->appointment($cancelled, $doctor, 'cancelled');
        $this->actingAs($doctor, 'sanctum');
        $this->getJson('/api/medical-records?search=Paciente')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $patient->id);
        $this->getJson('/api/medical-records?search=529.982.247-25')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/medical-records/'.$cancelled->id)->assertNotFound();
        $this->postJson('/api/medical-records/'.$patient->id.'/entries', ['category' => 'history', 'content' => 'Histórico fictício'])->assertCreated();
        $appointment->update(['status' => 'cancelled']);
        $this->getJson('/api/medical-records/'.$patient->id)->assertOk();
        $this->getJson('/api/medical-records')->assertJsonCount(1, 'data');
    }

    public function test_validates_entries_and_paginates_history(): void
    {
        $doctor = $this->role('medico');
        $patient = $this->patient();
        $this->appointment($patient, $doctor);
        $this->actingAs($doctor, 'sanctum');
        $this->postJson('/api/medical-records/'.$patient->id.'/entries', ['category' => 'invalid', 'content' => ' '])->assertUnprocessable()->assertJsonValidationErrors(['category', 'content']);
        $this->postJson('/api/medical-records/'.$patient->id.'/entries', ['category' => 'history', 'content' => str_repeat('a', 10001)])->assertUnprocessable()->assertJsonValidationErrors('content');
        for ($i = 0; $i < 21; $i++) {
            MedicalRecordEntry::create(['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'category' => 'history', 'content' => 'Registro fictício '.$i]);
        }
        $this->getJson('/api/medical-records/'.$patient->id.'?entries_page=2')->assertOk()->assertJsonCount(1, 'entries.data')->assertJsonPath('entries.current_page', 2);
        $this->getJson('/api/medical-records/'.$patient->id.'?notes_page=0')->assertUnprocessable();
    }
}
