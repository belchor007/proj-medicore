<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        return User::query()->select('id', 'name', 'email', 'role', 'is_active')->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validateUser($request);
        $user = new User;
        $user->forceFill($data);
        $user->is_active = true;
        $user->save();

        return response()->json($user->only('id', 'name', 'email', 'role', 'is_active'), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validateUser($request, $user);
        if ($user->is($request->user()) && ($data['role'] !== $user->role || ! $data['is_active'])) {
            throw ValidationException::withMessages(['role' => 'Você não pode alterar seu próprio perfil ou desativar sua conta.']);
        }

        DB::transaction(function () use ($user, $data) {
            $revoke = $user->role !== $data['role'] || $user->is_active !== $data['is_active'] || ! empty($data['password']);
            if (empty($data['password'])) unset($data['password']);
            $user->forceFill($data)->save();
            if ($revoke) $user->tokens()->delete();
        });

        return response()->json($user->only('id', 'name', 'email', 'role', 'is_active'));
    }

    private function validateUser(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'role' => ['required', Rule::in(['admin', 'medico', 'recepcao', 'financeiro'])],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:12', 'max:255'],
            ...($user ? ['is_active' => ['required', 'boolean']] : []),
        ]);
    }
}
