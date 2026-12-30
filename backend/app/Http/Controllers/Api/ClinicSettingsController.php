<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRequest;
use App\Models\ClinicSetting;
use App\Services\ApprovalService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ClinicSettingsController extends Controller
{
    private const STATES = ['AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS', 'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC', 'SP', 'SE', 'TO'];

    public function show()
    {
        $settings = ClinicSetting::findOrFail(1);
        return response()->json(['settings' => $settings->only([...ClinicSetting::FIELDS, 'version']), 'timezone' => 'America/Sao_Paulo'])->header('Cache-Control', 'no-store');
    }

    public function publicProfile()
    {
        $settings = ClinicSetting::findOrFail(1);
        return response()->json(['name' => $settings->name])->header('Cache-Control', 'no-store');
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['present', 'nullable', 'string', 'max:200'],
            'cnpj' => ['present', 'nullable', 'string', 'regex:/^(?:[A-Za-z0-9]{12}\d{2}|[A-Za-z0-9]{2}\.[A-Za-z0-9]{3}\.[A-Za-z0-9]{3}\/[A-Za-z0-9]{4}-\d{2})$/'],
            'phone' => ['present', 'nullable', 'string', 'max:30'],
            'email' => ['present', 'nullable', 'email', 'max:255'],
            'postal_code' => ['present', 'nullable', 'string', 'regex:/^\d{5}-?\d{3}$/'],
            'address' => ['present', 'nullable', 'string', 'max:255'],
            'address_number' => ['present', 'nullable', 'string', 'max:30'],
            'address_complement' => ['present', 'nullable', 'string', 'max:255'],
            'district' => ['present', 'nullable', 'string', 'max:150'],
            'city' => ['present', 'nullable', 'string', 'max:150'],
            'state' => ['present', 'nullable', Rule::in(self::STATES)],
            'expected_version' => ['required', 'integer', 'min:0'],
        ], [
            'name.required' => 'Informe o nome da clínica.',
            'cnpj.regex' => 'Confira o formato do CNPJ.',
            'postal_code.regex' => 'Informe um CEP com 8 dígitos.',
            'email.email' => 'Informe um e-mail válido.',
            'state.in' => 'Selecione uma UF válida.',
        ]);
        if ($data['cnpj'] !== null) $data['cnpj'] = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $data['cnpj']));
        if ($data['postal_code'] !== null) $data['postal_code'] = str_replace('-', '', $data['postal_code']);
        $version = (int) $data['expected_version'];
        unset($data['expected_version']);
        $result = DB::transaction(function () use ($request, $data, $version) {
            $settings = ClinicSetting::whereKey(1)->lockForUpdate()->firstOrFail();
            if ($settings->version !== $version) abort(409, 'Os dados foram alterados. Atualize a página antes de enviar novamente.');
            $before = $settings->only(ClinicSetting::FIELDS);
            if ($before === $data) return $settings;
            return ApprovalService::request($request->user(), 'clinic_settings', $settings->id, ['before' => $before, 'after' => $data, 'version' => $settings->version]);
        }, 3);
        if ($result instanceof ApprovalRequest) return response()->json(['message' => 'Configurações enviadas para aprovação; os dados atuais permanecem em uso.', 'approval_id' => $result->id], 202)->header('Cache-Control', 'no-store');
        return response()->json(['settings' => $result->only([...ClinicSetting::FIELDS, 'version']), 'timezone' => 'America/Sao_Paulo'])->header('Cache-Control', 'no-store');
    }
}
