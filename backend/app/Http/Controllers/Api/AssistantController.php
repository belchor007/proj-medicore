<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class AssistantController extends Controller
{
    private const PROFILES = [
        'admin' => 'Auxilie a administração em organização da clínica, gestão de usuários e processos. Não suponha acesso a dados ou configurações reais.',
        'medico' => 'Auxilie profissionais médicos com informações gerais e organização do trabalho. Não faça diagnóstico ou prescrição individualizada. Reforce a necessidade de avaliação profissional e fontes confiáveis quando adequado.',
        'recepcao' => 'Auxilie a recepção com comunicação, organização de agendas e dúvidas administrativas. Não faça triagem clínica nem dê orientação médica individualizada.',
        'financeiro' => 'Auxilie o financeiro com conceitos gerais de contas, organização de cobranças e relatórios. Não afirme que consultou valores reais nem substitua orientação contábil especializada.',
    ];

    public function store(Request $request)
    {
        $role = $request->user()->role;
        abort_unless(isset(self::PROFILES[$role]), 403);
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['sometimes', 'array', 'max:12'],
            'history.*' => ['required', 'array:role,content'],
            'history.*.role' => ['required', Rule::in(['user', 'assistant'])],
            'history.*.content' => ['required', 'string', 'max:2000'],
        ]);
        $key = config('services.openai.key');
        if (! is_string($key) || trim($key) === '') {
            return response()->json(['message' => 'O assistente ainda não foi configurado pelo administrador.', 'code' => 'not_configured'], 503);
        }

        $instructions = 'Você é um assistente do MedCore. Responda em português brasileiro, com clareza e sem inventar informações. '
            .'Você não possui acesso a pacientes, agenda, finanças, usuários ou prontuários, e não pode efetuar operações no sistema. '
            .'Não peça dados pessoais, de saúde ou informações confidenciais. O usuário é responsável pelas decisões. '
            .self::PROFILES[$role];
        $input = array_map(fn ($item) => ['role' => $item['role'], 'content' => $item['content']], $data['history'] ?? []);
        $input[] = ['role' => 'user', 'content' => $data['message']];

        try {
            $response = Http::withToken($key)->acceptJson()->timeout(30)->post('https://api.openai.com/v1/responses', [
                'model' => config('services.openai.model'), 'instructions' => $instructions,
                'input' => $input, 'store' => false, 'max_output_tokens' => 800,
            ]);
        } catch (ConnectionException $exception) {
            return response()->json(['message' => 'Não foi possível conectar ao assistente. Tente novamente.', 'code' => 'unavailable'], 502);
        }

        if (! $response->successful() || $response->json('status') !== 'completed') {
            return response()->json(['message' => 'O assistente está indisponível no momento. Tente novamente.', 'code' => 'unavailable'], 502);
        }
        $parts = [];
        foreach ($response->json('output', []) as $item) {
            if (($item['type'] ?? null) !== 'message') continue;
            foreach ($item['content'] ?? [] as $content) {
                if (($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) $parts[] = $content['text'];
                if (($content['type'] ?? null) === 'refusal' && is_string($content['refusal'] ?? null)) $parts[] = $content['refusal'];
            }
        }
        $reply = trim(implode("\n", $parts));
        if ($reply === '') return response()->json(['message' => 'O assistente não retornou uma resposta. Tente novamente.', 'code' => 'unavailable'], 502);
        return response()->json(['reply' => $reply]);
    }
}
