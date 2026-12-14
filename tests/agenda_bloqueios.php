<?php

if (getenv('AGENDA_TESTE_DESCARTAVEL') !== '1') {
    fwrite(STDERR, "Use somente um servidor e banco descartáveis. Defina AGENDA_TESTE_DESCARTAVEL=1, AGENDA_TESTE_URL, AGENDA_TESTE_EMAIL, AGENDA_TESTE_SENHA e AGENDA_TESTE_PROFISSIONAL.\n");
    exit(1);
}

$base = rtrim((string) getenv('AGENDA_TESTE_URL'), '/');
$url = parse_url($base);
$email = (string) getenv('AGENDA_TESTE_EMAIL');
$senha = (string) getenv('AGENDA_TESTE_SENHA');
$profissional = (string) getenv('AGENDA_TESTE_PROFISSIONAL');
if (!$url || !in_array($url['host'] ?? '', ['localhost', '127.0.0.1', '::1'], true)
    || ($url['scheme'] ?? '') !== 'http' || !$email || !$senha || !ctype_digit($profissional) || (int) $profissional < 1) {
    throw new RuntimeException('Informe a URL HTTP local, as credenciais e o ID de um profissional ativo no banco descartável.');
}

$cookie = '';
function requisitar(string $caminho, ?array $dados = null): array
{
    global $base, $cookie;
    $cabecalhos = ["Cookie: $cookie"];
    if ($dados !== null) {
        $cabecalhos[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    $opcoes = [
        'method' => $dados === null ? 'GET' : 'POST',
        'header' => implode("\r\n", $cabecalhos),
        'ignore_errors' => true,
        'follow_location' => 0,
    ];
    if ($dados !== null) {
        $opcoes['content'] = http_build_query($dados);
    }
    $corpo = file_get_contents($base . $caminho, false, stream_context_create(['http' => $opcoes]));
    if ($corpo === false || !isset($http_response_header[0])) {
        throw new RuntimeException('Falha ao acessar o servidor de teste.');
    }
    foreach ($http_response_header as $cabecalho) {
        if (stripos($cabecalho, 'Set-Cookie: PHPSESSID=') === 0) {
            $cookie = explode(';', trim(substr($cabecalho, strlen('Set-Cookie: '))), 2)[0];
        }
    }
    preg_match('/\s(\d{3})\s/', $http_response_header[0], $status);
    return [(int) ($status[1] ?? 0), $corpo];
}

function conferir(bool $condicao, string $mensagem): void
{
    if (!$condicao) {
        throw new RuntimeException($mensagem);
    }
}

function jsonResposta(array $resposta): array
{
    return json_decode($resposta[1], true, 512, JSON_THROW_ON_ERROR);
}

[$status, $login] = requisitar('/owner/login.php');
conferir($status === 200 && preg_match('/name="csrf_token" value="([^"]+)"/', $login, $tokenLogin) === 1, 'Não foi possível iniciar o login.');
[$status] = requisitar('/owner/login.php', ['email' => $email, 'senha' => $senha, 'csrf_token' => $tokenLogin[1]]);
conferir($status === 302, 'Falha ao autenticar o proprietário de teste.');
$opcoes = jsonResposta(requisitar('/owner/agenda.php?acao=opcoes'));
conferir(!empty($opcoes['ok']) && !empty($opcoes['podeGerenciarTudo']), 'A conta de teste precisa poder gerenciar a agenda.');
$token = $opcoes['csrfToken'];
$motivo = 'Teste isolado ' . bin2hex(random_bytes(8));
$dados = [
    'csrf_token' => $token,
    'profissional_id' => $profissional,
    'data' => '2037-01-15',
    'hora_inicio' => '09:00',
    'hora_fim' => '10:00',
    'motivo' => $motivo,
];
$id = null;
try {
    $resposta = requisitar('/owner/agenda.php', ['acao' => 'bloquear'] + $dados);
    conferir($resposta[0] === 200 && !empty(jsonResposta($resposta)['ok']), 'Falha ao criar bloqueio.');
    $listar = static fn (): array => jsonResposta(requisitar('/owner/agenda.php?acao=listar_periodo&inicio=2037-01-15&fim=2037-01-16'))['bloqueios'];
    $encontrados = array_values(array_filter($listar(), static fn ($b): bool => $b['motivo'] === $motivo));
    conferir(count($encontrados) === 1, 'Bloqueio criado não apareceu na listagem.');
    $id = (int) $encontrados[0]['id'];

    $resposta = requisitar('/owner/agenda.php', ['acao' => 'editar_bloqueio', 'id' => $id] + array_replace($dados, ['hora_fim' => '08:00']));
    conferir($resposta[0] === 400, 'Horário final inválido foi aceito.');
    $resposta = requisitar('/owner/agenda.php', ['acao' => 'excluir_bloqueio', 'id' => $id, 'csrf_token' => 'inválido']);
    conferir($resposta[0] === 403, 'Exclusão sem CSRF válido foi aceita.');

    $resposta = requisitar('/owner/agenda.php', ['acao' => 'editar_bloqueio', 'id' => $id] + array_replace($dados, ['hora_fim' => '10:30']));
    conferir($resposta[0] === 200 && !empty(jsonResposta($resposta)['ok']), 'Falha ao editar bloqueio.');
    $encontrados = array_values(array_filter($listar(), static fn ($b): bool => (int) $b['id'] === $id));
    conferir(count($encontrados) === 1 && $encontrados[0]['data_hora_fim'] === '2037-01-15 10:30:00', 'Alteração não persistiu.');

    $resposta = requisitar('/owner/agenda.php', ['acao' => 'excluir_bloqueio', 'id' => $id, 'csrf_token' => $token]);
    conferir($resposta[0] === 200 && !empty(jsonResposta($resposta)['ok']), 'Falha ao excluir bloqueio.');
    conferir(count(array_filter($listar(), static fn ($b): bool => (int) $b['id'] === $id)) === 0, 'Bloqueio excluído ainda aparece na listagem.');
    $resposta = requisitar('/owner/agenda.php', ['acao' => 'excluir_bloqueio', 'id' => $id, 'csrf_token' => $token]);
    conferir($resposta[0] === 404, 'Bloqueio inexistente não foi identificado.');
    $id = null;
    echo "OK: criação, validação, CSRF, edição, persistência e exclusão de bloqueios.\n";
} finally {
    if ($id !== null) {
        $resposta = requisitar('/owner/agenda.php', ['acao' => 'excluir_bloqueio', 'id' => $id, 'csrf_token' => $token]);
        if ($resposta[0] !== 200 && $resposta[0] !== 404) {
            fwrite(STDERR, "Falha ao limpar o bloqueio de teste $id.\n");
        }
    }
}
