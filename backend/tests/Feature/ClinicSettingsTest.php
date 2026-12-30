<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ClinicSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role, bool $manager = false): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_sector_manager' => $manager])->save();
        return $user->fresh();
    }

    private function payload(): array
    {
        return ['name' => 'Clínica fictícia', 'legal_name' => 'Empresa fictícia', 'cnpj' => '12.345.678/0001-90', 'phone' => '(61) 99999-0000', 'email' => 'clinica@example.test', 'postal_code' => '70000-000', 'address' => 'Rua fictícia', 'address_number' => '123', 'address_complement' => 'Sala 1', 'district' => 'Centro', 'city' => 'Brasília', 'state' => 'DF', 'expected_version' => 0];
    }

    public function test_settings_require_admin_and_public_profile_shares_only_name(): void
    {
        $this->getJson('/api/clinic/settings')->assertUnauthorized();
        $this->getJson('/api/clinic/public-profile')->assertUnauthorized();
        foreach (['medico', 'recepcao', 'financeiro'] as $role) {
            $this->actingAs($this->user($role), 'sanctum');
            $this->getJson('/api/clinic/settings')->assertForbidden();
            $this->putJson('/api/clinic/settings', $this->payload())->assertForbidden();
            $this->getJson('/api/clinic/public-profile')->assertOk()->assertExactJson(['name' => null])->assertHeader('Cache-Control', 'no-store, private');
        }
        $this->actingAs($this->user('admin'), 'sanctum')->getJson('/api/clinic/settings')->assertOk()->assertJsonPath('settings.version', 0)->assertJsonPath('timezone', 'America/Sao_Paulo');
    }

    public function test_initial_settings_remain_pending_until_another_administrative_manager_approves(): void
    {
        $requester = $this->user('admin');
        $manager = $this->user('admin', true);
        $this->actingAs($requester, 'sanctum');
        $id = $this->putJson('/api/clinic/settings', $this->payload())->assertAccepted()->json('approval_id');
        $this->getJson('/api/clinic/settings')->assertOk()->assertJsonPath('settings.name', null)->assertJsonPath('settings.version', 0);
        $this->getJson('/api/clinic/public-profile')->assertExactJson(['name' => null]);
        $this->assertStringNotContainsString('Clínica fictícia', DB::table('approval_requests')->where('id', $id)->value('details'));
        $this->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $this->actingAs($this->user('recepcao', true), 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertForbidden();
        $this->actingAs($manager, 'sanctum')->getJson('/api/approvals')->assertOk()->assertJsonPath('data.0.kind', 'clinic_settings')->assertJsonPath('data.0.details.after.name', 'Clínica fictícia');
        $this->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->getJson('/api/clinic/settings')->assertOk()->assertJsonPath('settings.name', 'Clínica fictícia')->assertJsonPath('settings.cnpj', '12345678000190')->assertJsonPath('settings.postal_code', '70000000')->assertJsonPath('settings.version', 1);
        $this->assertDatabaseHas('clinic_settings_audit_logs', ['user_id' => $manager->id, 'approval_request_id' => $id, 'version' => 1]);
        $this->actingAs($this->user('financeiro'), 'sanctum')->getJson('/api/clinic/public-profile')->assertOk()->assertExactJson(['name' => 'Clínica fictícia']);
    }

    public function test_conflicting_requests_are_not_applied_and_unchanged_settings_do_not_create_requests(): void
    {
        $requester = $this->user('admin');
        $manager = $this->user('admin', true);
        $this->actingAs($requester, 'sanctum');
        $first = $this->putJson('/api/clinic/settings', $this->payload())->assertAccepted()->json('approval_id');
        $second = $this->putJson('/api/clinic/settings', [...$this->payload(), 'name' => 'Outra clínica fictícia'])->assertAccepted()->json('approval_id');
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$first.'/approve')->assertOk();
        $this->postJson('/api/approvals/'.$second.'/approve')->assertStatus(409);
        $this->postJson('/api/approvals/'.$second.'/reject')->assertOk();
        $this->actingAs($requester, 'sanctum')->putJson('/api/clinic/settings', $this->payload())->assertStatus(409);
        $this->putJson('/api/clinic/settings', [...$this->payload(), 'expected_version' => 1])->assertOk()->assertJsonPath('settings.version', 1);
        $this->assertDatabaseCount('approval_requests', 2);
        $this->assertDatabaseHas('clinic_settings', ['id' => 1, 'name' => 'Clínica fictícia', 'version' => 1]);
    }

    public function test_invalid_data_is_rejected_without_a_request(): void
    {
        $this->actingAs($this->user('admin'), 'sanctum');
        $this->putJson('/api/clinic/settings', [...$this->payload(), 'name' => ' ', 'cnpj' => '123', 'postal_code' => '123', 'state' => 'XX', 'email' => 'inválido'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'cnpj', 'postal_code', 'state', 'email']);
        $this->assertDatabaseCount('approval_requests', 0);
    }

    public function test_alphanumeric_document_is_normalized_and_timezone_cannot_be_changed_here(): void
    {
        $requester = $this->user('admin');
        $manager = $this->user('admin', true);
        $id = $this->actingAs($requester, 'sanctum')->putJson('/api/clinic/settings', [...$this->payload(), 'cnpj' => 'ab.123.cde/0001-09', 'timezone' => 'UTC'])->assertAccepted()->json('approval_id');
        $this->actingAs($manager, 'sanctum')->postJson('/api/approvals/'.$id.'/approve')->assertOk();
        $this->getJson('/api/clinic/settings')->assertOk()->assertJsonPath('settings.cnpj', 'AB123CDE000109')->assertJsonPath('timezone', 'America/Sao_Paulo')->assertJsonMissingPath('settings.timezone');
    }
}
