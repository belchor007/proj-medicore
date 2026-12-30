<?php

namespace Tests\Feature;

use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientManagementTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();
        return $user->fresh();
    }

    public function test_reception_can_create_search_and_edit_patient_with_audit(): void
    {
        $user = $this->user('recepcao');
        $this->actingAs($user, 'sanctum');
        $response = $this->postJson('/api/patients', ['name' => 'Ana Exemplo', 'cpf' => '529.982.247-25', 'birth_date' => '1990-01-01', 'phone' => '11999999999'])->assertCreated()->assertJsonPath('cpf', '52998224725');
        $id = $response->json('id');
        $this->getJson('/api/patients?search=Ana')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/patients?search=529.982')->assertOk()->assertJsonCount(1);
        $this->getJson('/api/patients?search=Outro')->assertOk()->assertJsonCount(0);
        $this->patchJson('/api/patients/'.$id, ['address_complement' => 'Sala 2'])->assertOk()->assertJsonPath('name', 'Ana Exemplo');
        $this->assertDatabaseHas('patient_audit_logs', ['patient_id' => $id, 'user_id' => $user->id, 'action' => 'created']);
        $this->assertDatabaseHas('patient_audit_logs', ['patient_id' => $id, 'user_id' => $user->id, 'action' => 'updated']);
    }

    public function test_validation_rejects_invalid_and_duplicate_cpfs_and_future_dates(): void
    {
        $this->actingAs($this->user('recepcao'), 'sanctum');
        $this->postJson('/api/patients', ['name' => '', 'cpf' => '11111111111'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'cpf']);
        $this->postJson('/api/patients', ['name' => 'Teste', 'cpf' => ['x']])->assertUnprocessable()->assertJsonValidationErrors('cpf');
        Patient::create(['name' => 'Cadastro anterior', 'cpf' => '529.982.247-25']);
        $this->postJson('/api/patients', ['name' => 'Outro', 'cpf' => '52998224725'])->assertUnprocessable()->assertJsonValidationErrors('cpf');
        $this->postJson('/api/patients', ['name' => 'Outro', 'cpf' => '11144477735', 'birth_date' => '2999-01-01'])->assertUnprocessable()->assertJsonValidationErrors('birth_date');
        $this->assertDatabaseCount('patient_audit_logs', 0);
    }

    public function test_physician_can_view_but_not_modify_and_finance_is_denied(): void
    {
        $patient = Patient::create(['name' => 'Paciente', 'cpf' => '52998224725']);
        $this->actingAs($this->user('medico'), 'sanctum')->getJson('/api/patients/'.$patient->id)->assertOk();
        $this->patchJson('/api/patients/'.$patient->id, ['name' => 'Alterado'])->assertForbidden();
        $this->actingAs($this->user('financeiro'), 'sanctum')->getJson('/api/patients')->assertForbidden();
    }

    public function test_admin_deletion_is_audited(): void
    {
        $patient = Patient::create(['name' => 'Paciente', 'cpf' => '52998224725']);
        $admin = $this->user('admin');
        $id = $this->actingAs($admin, 'sanctum')->deleteJson('/api/patients/'.$patient->id)->assertAccepted()->json('approval_id');
        $manager = $this->user('admin');
        $manager->forceFill(['is_sector_manager' => true])->save();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->assertDatabaseHas('patient_audit_logs', ['patient_id' => $patient->id, 'user_id' => $manager->id, 'action' => 'deleted']);
    }

    public function test_address_details_and_selected_operator_are_saved_without_losing_existing_address(): void
    {
        $patient = Patient::create(['name' => 'Paciente', 'cpf' => '52998224725', 'address' => 'Rua antiga', 'health_insurance' => 'Convênio anterior']);
        $this->actingAs($this->user('recepcao'), 'sanctum');
        $id = $this->patchJson('/api/patients/'.$patient->id, ['postal_code' => '01234-567', 'address_number' => '123A', 'address_complement' => 'Sala 4', 'health_insurance' => 'Operadora exemplo', 'health_insurance_ans_id' => '123456'])->assertAccepted()->json('approval_id');
        $manager = $this->user('recepcao');
        $manager->forceFill(['is_sector_manager' => true])->save();
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->getJson('/api/patients/'.$patient->id)->assertOk()->assertJsonPath('postal_code', '01234567')->assertJsonPath('address', 'Rua antiga')->assertJsonPath('address_number', '123A')->assertJsonPath('address_complement', 'Sala 4')->assertJsonPath('health_insurance_ans_id', '123456');
        $this->patchJson('/api/patients/'.$patient->id, ['postal_code' => '123', 'health_insurance_ans_id' => 'abc'])->assertUnprocessable()->assertJsonValidationErrors(['postal_code', 'health_insurance_ans_id']);
        $this->assertDatabaseHas('patients', ['id' => $patient->id, 'address' => 'Rua antiga', 'postal_code' => '01234567']);
    }
}
