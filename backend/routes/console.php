<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('medcore:admin', function () {
    if (User::where('role', 'admin')->exists()) {
        $this->error('Já existe um administrador. Use o painel para gerenciar usuários.');
        return 1;
    }

    $name = $this->ask('Nome do administrador');
    $email = $this->ask('E-mail do administrador');
    $password = $this->secret('Senha (mínimo de 12 caracteres)');
    $confirmation = $this->secret('Confirme a senha');
    $data = compact('name', 'email', 'password');
    $validator = Validator::make($data, [
        'name' => ['required', 'string', 'max:255'],
        'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        'password' => ['required', 'string', 'min:12', 'max:255'],
    ]);
    if ($validator->fails() || $password !== $confirmation) {
        foreach ($validator->errors()->all() as $error) $this->error($error);
        if ($password !== $confirmation) $this->error('As senhas não coincidem.');
        return 1;
    }
    $user = new User;
    $user->forceFill([...$data, 'role' => 'admin', 'is_active' => true])->save();
    $this->info('Administrador criado.');
    return 0;
})->purpose('Cria o primeiro administrador do MedCore');
