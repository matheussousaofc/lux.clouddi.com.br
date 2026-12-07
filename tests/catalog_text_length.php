<?php

require_once __DIR__ . '/../includes/catalog_uploads.php';

if (catalogoComprimentoUtf8('ação') !== 4) {
    throw new RuntimeException('A contagem UTF-8 não reconheceu caracteres acentuados.');
}

if (catalogoComprimentoUtf8("serviço\nnovo") !== 12) {
    throw new RuntimeException('A contagem UTF-8 não preservou quebras de linha.');
}

if (catalogoComprimentoUtf8("\xFF") !== false) {
    throw new RuntimeException('A contagem UTF-8 aceitou uma sequência inválida.');
}

fwrite(STDOUT, "OK: comprimentos UTF-8 verificados.\n");
