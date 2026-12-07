<?php
require_once __DIR__ . '/../includes/cadastro_codigos.php';

function esperarCodigo(string $esperado, string $tipo, int $numero): void
{
    $obtido = formatarCodigoCadastro($tipo, $numero);
    if ($obtido !== $esperado) {
        throw new RuntimeException("Esperado {$esperado}, recebido {$obtido}.");
    }
}

function esperarExcecao(callable $acao, string $classe): void
{
    try {
        $acao();
    } catch (Throwable $e) {
        if ($e instanceof $classe) {
            return;
        }
        throw $e;
    }

    throw new RuntimeException("Era esperada uma exceção {$classe}.");
}

esperarCodigo('00001', 'companies', 1);
esperarCodigo('00001', 'categorias_servicos', 1);
esperarCodigo('99999', 'categorias_servicos', 99999);
esperarCodigo('99999', 'companies', 99999);
esperarCodigo('000001', 'clientes', 1);
esperarCodigo('999999', 'clientes', 999999);
esperarExcecao(static fn () => formatarCodigoCadastro('companies', 100000), OutOfRangeException::class);
esperarExcecao(static fn () => formatarCodigoCadastro('clientes', 1000000), OutOfRangeException::class);
esperarExcecao(static fn () => formatarCodigoCadastro('unknown', 1), InvalidArgumentException::class);

fwrite(STDOUT, "OK: códigos numéricos, tamanhos fixos e limites verificados.\n");
