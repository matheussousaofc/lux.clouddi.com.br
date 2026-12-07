<?php

function catalogoComprimentoUtf8(string $texto)
{
    if (preg_match('//u', $texto) !== 1) {
        return false;
    }

    if (function_exists('mb_strlen')) {
        return mb_strlen($texto, 'UTF-8');
    }

    $comprimento = preg_match_all('/./us', $texto, $correspondencias);
    return $comprimento === false ? false : $comprimento;
}

function catalogoDiretorioUpload(string $tipo): string
{
    $diretorios = [
        'categorias_servicos' => 'categorias-servicos',
        'servicos' => 'servicos',
    ];

    if (!isset($diretorios[$tipo])) {
        throw new InvalidArgumentException('Tipo de imagem de catálogo inválido.');
    }

    return $diretorios[$tipo];
}

function salvarImagemCatalogo(array $arquivo, string $tipo, int $companyId): string
{
    if ($companyId < 1 || ($arquivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Não foi possível receber a imagem enviada.');
    }

    $diretorio = catalogoDiretorioUpload($tipo);
    $extensao = strtolower(pathinfo((string) ($arquivo['name'] ?? ''), PATHINFO_EXTENSION));
    $mimesPermitidos = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    if (
        !isset($mimesPermitidos[$extensao])
        || !isset($arquivo['size'])
        || (int) $arquivo['size'] > 8 * 1024 * 1024
        || !isset($arquivo['tmp_name'])
    ) {
        throw new RuntimeException('Envie uma imagem JPG ou PNG válida, de até 8 MB.');
    }

    $imagem = getimagesize((string) $arquivo['tmp_name']);
    if ($imagem === false || $imagem['mime'] !== $mimesPermitidos[$extensao]) {
        throw new RuntimeException('O arquivo enviado não é uma imagem JPG ou PNG válida.');
    }

    $pasta = __DIR__ . '/../uploads/' . $diretorio . '/';
    if (!is_dir($pasta) && !mkdir($pasta, 0755, true) && !is_dir($pasta)) {
        throw new RuntimeException('Não foi possível preparar a pasta de imagens do catálogo.');
    }

    $nomeArquivo = $companyId . '_' . bin2hex(random_bytes(12)) . '.' . $extensao;
    if (!move_uploaded_file((string) $arquivo['tmp_name'], $pasta . $nomeArquivo)) {
        throw new RuntimeException('Não foi possível salvar a imagem enviada.');
    }

    return '/uploads/' . $diretorio . '/' . $nomeArquivo;
}

function removerImagemCatalogo(?string $caminho, string $tipo, int $companyId): bool
{
    if ($caminho === null || $caminho === '' || $companyId < 1) {
        return true;
    }

    $diretorio = catalogoDiretorioUpload($tipo);
    $urlPath = parse_url($caminho, PHP_URL_PATH);
    if (!is_string($urlPath)) {
        return false;
    }

    $prefixo = '/uploads/' . $diretorio . '/';
    $caminhoNormalizado = '/' . ltrim($urlPath, '/');
    $nomeArquivo = substr($caminhoNormalizado, strlen($prefixo));
    if (
        strpos($caminhoNormalizado, $prefixo) !== 0
        || $nomeArquivo === ''
        || basename($nomeArquivo) !== $nomeArquivo
        || strpos($nomeArquivo, $companyId . '_') !== 0
    ) {
        return false;
    }

    $pastaReal = realpath(__DIR__ . '/../uploads/' . $diretorio);
    $arquivoReal = $pastaReal === false ? false : realpath($pastaReal . DIRECTORY_SEPARATOR . $nomeArquivo);
    $prefixoReal = $pastaReal === false ? '' : rtrim($pastaReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $arquivoComparavel = DIRECTORY_SEPARATOR === '\\' ? strtolower((string) $arquivoReal) : (string) $arquivoReal;
    $prefixoComparavel = DIRECTORY_SEPARATOR === '\\' ? strtolower($prefixoReal) : $prefixoReal;

    if (
        $arquivoReal === false
        || strpos($arquivoComparavel, $prefixoComparavel) !== 0
        || !is_file($arquivoReal)
    ) {
        return $arquivoReal === false;
    }

    return unlink($arquivoReal);
}
