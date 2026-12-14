<?php
require_once __DIR__ . '/../includes/assets.php';

$recurso = '/assets/css/lux-theme.css';
$url = urlRecursoVersionado($recurso);
$hash = hash_file('sha256', dirname(__DIR__) . $recurso);
if ($hash === false || $url !== $recurso . '?v=' . $hash) {
    throw new RuntimeException('A URL deve conter o hash do conteúdo do recurso.');
}
if (urlRecursoVersionado($recurso) !== $url) {
    throw new RuntimeException('Um recurso inalterado deve manter a mesma URL.');
}

foreach (['/assets/css/../img/logo.png', 'https://example.com/style.css', '/uploads/test.png'] as $invalido) {
    try {
        urlRecursoVersionado($invalido);
    } catch (InvalidArgumentException $e) {
        continue;
    }
    throw new RuntimeException('Caminhos inválidos não devem ser aceitos.');
}

$recursoAusente = false;
try {
    urlRecursoVersionado('/assets/css/arquivo-inexistente-para-teste.css');
} catch (RuntimeException $e) {
    $recursoAusente = true;
}
if (!$recursoAusente) {
    throw new RuntimeException('Um recurso inexistente não deve gerar uma URL de sucesso.');
}

$fixture = sys_get_temp_dir() . '/uply-assets-' . bin2hex(random_bytes(8));
$arquivoFixture = $fixture . '/assets/css/fixture.css';
$helperFixture = $fixture . '/includes/assets.php';
if (!mkdir($fixture . '/assets/css', 0700, true) || !mkdir($fixture . '/includes', 0700, true)) {
    throw new RuntimeException('Não foi possível preparar a cópia de teste.');
}

try {
    if (!copy(__DIR__ . '/../includes/assets.php', $helperFixture)
        || file_put_contents($arquivoFixture, 'primeiro') === false) {
        throw new RuntimeException('Não foi possível criar os recursos de teste.');
    }

    $obterUrl = static function () use ($helperFixture): string {
        $processo = proc_open(
            [PHP_BINARY, '-r', 'require $argv[1]; echo urlRecursoVersionado("/assets/css/fixture.css");', $helperFixture],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        if (!is_resource($processo)) {
            throw new RuntimeException('Não foi possível iniciar o processo de teste.');
        }
        $saida = stream_get_contents($pipes[1]);
        $erro = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        if (proc_close($processo) !== 0 || !is_string($saida)) {
            throw new RuntimeException('Falha ao calcular versão em outra requisição: ' . $erro);
        }
        return $saida;
    };

    $primeira = $obterUrl();
    if ($obterUrl() !== $primeira) {
        throw new RuntimeException('A versão deve permanecer igual entre requisições sem alterações.');
    }
    $dataOriginal = filemtime($arquivoFixture);
    if (file_put_contents($arquivoFixture, 'segundo!') === false
        || $dataOriginal === false || !touch($arquivoFixture, $dataOriginal)) {
        throw new RuntimeException('Não foi possível atualizar o recurso de teste.');
    }
    if ($obterUrl() === $primeira) {
        throw new RuntimeException('Alterar o conteúdo deve mudar a versão mesmo com data e tamanho iguais.');
    }
} finally {
    if (is_file($arquivoFixture)) {
        unlink($arquivoFixture);
    }
    if (is_file($helperFixture)) {
        unlink($helperFixture);
    }
    rmdir($fixture . '/assets/css');
    rmdir($fixture . '/assets');
    rmdir($fixture . '/includes');
    rmdir($fixture);
}

fwrite(STDOUT, "OK: URLs estáveis por conteúdo e erros explícitos para recursos inválidos.\n");
