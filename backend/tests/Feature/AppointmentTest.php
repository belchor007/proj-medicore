<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    private function payload(Patient $patient, User $doctor): array
    {
        return ['patient_id' => $patient->id, 'doctor_id' => $doctor->id, 'starts_at' => '2027-01-12T09:00', 'ends_at' => '2027-01-12T10:00', 'status' => 'scheduled'];
    }

    public function test_reception_can_schedule_reschedule_cancel_and_audit(): void
    {
        $patient = Patient::create(['name' => 'Paciente', 'cpf' => '52998224725']);
        $doctor = $this->role('medico');
        $reception = $this->role('recepcao');
        $this->actingAs($reception, 'sanctum');
        $data = $this->payload($patient, $doctor);
        $id = $this->postJson('/api/appointments', $data)->assertCreated()->assertJsonPath('patient.name', 'Paciente')->json('id');
        $this->postJson('/api/appointments', [...$data, 'starts_at' => '2027-01-12T09:30', 'ends_at' => '2027-01-12T10:30'])->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->postJson('/api/appointments', [...$data, 'starts_at' => '2027-01-12T10:00', 'ends_at' => '2027-01-12T11:00'])->assertCreated();
        $this->putJson('/api/appointments/'.$id, [...$data, 'status' => 'cancelled'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson('/api/appointments', $data)->assertCreated();
        $this->putJson('/api/appointments/'.$id, $data)->assertUnprocessable()->assertJsonValidationErrors('starts_at');
        $this->putJson('/api/appointments/'.$id, [...$data, 'starts_at' => '2027-01-12T11:00', 'ends_at' => '2027-01-12T11:30', 'status' => 'confirmed'])->assertOk();
        $this->assertDatabaseHas('appointment_audit_logs', ['appointment_id' => $id, 'user_id' => $reception->id, 'action' => 'created']);
        $this->assertDatabaseHas('appointment_audit_logs', ['appointment_id' => $id, 'user_id' => $reception->id, 'action' => 'updated']);
    }

    public function test_doctor_sees_only_own_consultations_and_cannot_change_them(): void
    {
        $patient = Patient::create(['name' => 'Paciente', 'cpf' => '52998224725']);
        $doctor = $this->role('medico');
        $other = $this->role('medico');
        $this->actingAs($this->role('admin'), 'sanctum');
        $data = $this->payload($patient, $doctor);
        $id = $this->postJson('/api/appointments', $data)->assertCreated()->json('id');
        $this->postJson('/api/appointments', $this->payload($patient, $other))->assertCreated();
        $this->actingAs($doctor, 'sanctum')->getJson('/api/appointments?date=2027-01-12')->assertOk()->assertJsonCount(1)->assertJsonPath('0.doctor_id', $doctor->id);
        $this->putJson('/api/appointments/'.$id, $data)->assertForbidden();
        $this->getJson('/api/appointment-doctors')->assertForbidden();
        $this->actingAs($this->role('financeiro'), 'sanctum')->getJson('/api/appointments?date=2027-01-12')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/appointments?date=2027-01-12')->assertUnauthorized();
    }

    public function test_validations_inactive_doctors_and_linked_patient(): void
    {
        $patient = Patient::create(['name' => 'Paciente', 'cpf' => '52998224725']);
        $doctor = $this->role('medico');
        $admin = $this->role('admin');
        $this->actingAs($admin, 'sanctum');
        $data = $this->payload($patient, $doctor);
        $this->postJson('/api/appointments', [...$data, 'ends_at' => '2027-01-12T08:59'])->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->postJson('/api/appointments', [...$data, 'doctor_id' => $admin->id])->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
        $id = $this->postJson('/api/appointments', $data)->assertCreated()->json('id');
        $doctor->forceFill(['is_active' => false])->save();
        $this->postJson('/api/appointments', [...$data, 'starts_at' => '2027-01-12T12:00', 'ends_at' => '2027-01-12T13:00'])->assertUnprocessable()->assertJsonValidationErrors('doctor_id');
        $this->putJson('/api/appointments/'.$id, [...$data, 'status' => 'cancelled'])->assertOk();
        $this->deleteJson('/api/patients/'.$patient->id)->assertStatus(409);
        $this->assertDatabaseHas('patients', ['id' => $patient->id]);
    }

    public function test_brasilia_wall_time_is_preserved_even_when_server_timezone_differs(): void
    {
        $previousTimezone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Auckland');
        try {
            $patient = Patient::create(['name' => 'Paciente', 'cpf' => '52998224725']);
            $doctor = $this->role('medico');
            $this->actingAs($this->role('recepcao'), 'sanctum');
            $data = [...$this->payload($patient, $doctor), 'starts_at' => '2027-01-12T23:00', 'ends_at' => '2027-01-12T23:30'];
            $this->postJson('/api/appointments', $data)->assertCreated()->assertJsonPath('starts_at', '2027-01-12 23:00:00');
            $this->getJson('/api/appointments?date=2027-01-12')->assertOk()->assertJsonCount(1)->assertJsonPath('0.starts_at', '2027-01-12 23:00:00');
            $this->getJson('/api/appointments?date=2027-01-13')->assertOk()->assertJsonCount(0);
        } finally {
            date_default_timezone_set($previousTimezone);
        }
    }
}
