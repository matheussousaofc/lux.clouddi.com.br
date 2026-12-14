<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/assets.php';

function iniciarSessao(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function renovarSessaoAposLogin(): void
{
    iniciarSessao();
    session_regenerate_id(true);
    $_SESSION = [];
}

function tokenCsrf(): string
{
    iniciarSessao();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function validarTokenCsrf(): bool
{
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function exigirTokenCsrf(): void
{
    iniciarSessao();
    if (!validarTokenCsrf()) {
        http_response_code(403);
        exit('Requisição inválida. Atualize a página e tente novamente.');
    }
}

function exigirMaster(): void
{
    iniciarSessao();
    if (($_SESSION['tipo'] ?? '') !== 'master') {
        header('Location: login.php');
        exit;
    }
}

function exigirOwner(): void
{
    iniciarSessao();
    if (($_SESSION['tipo'] ?? '') !== 'owner') {
        header('Location: /owner/login.php');
        exit;
    }
    if (empty($_SESSION['company_id'])) {
        header('Location: /owner/empresa_cadastro.php');
        exit;
    }

    if (!empresaTemAcessoAtivo((int) $_SESSION['company_id'])) {
        header('Location: /owner/assinatura.php');
        exit;
    }
}

function empresaTemAcessoAtivo(int $companyId): bool
{
    if ($companyId < 1) {
        return false;
    }

    $stmt = getDB()->prepare('
        SELECT c.ativo, c.status_mensalidade,
               CASE
                   WHEN sp.duracao_dias IS NOT NULL
                    AND cs.status = "ativa"
                    AND cs.proxima_cobranca IS NOT NULL
                    AND cs.proxima_cobranca <= CURRENT_DATE
                   THEN 1 ELSE 0
               END AS teste_expirado
        FROM companies c
        LEFT JOIN company_subscriptions cs ON cs.company_id = c.id
        LEFT JOIN subscription_plans sp ON sp.id = cs.plan_id
        WHERE c.id = ?
        LIMIT 1
    ');
    $stmt->execute([$companyId]);
    $empresa = $stmt->fetch();

    return $empresa
        && (int) $empresa['ativo'] === 1
        && $empresa['status_mensalidade'] === 'ativa'
        && (int) $empresa['teste_expirado'] === 0;
}

function limiteProfissionaisAtivo(int $companyId): ?int
{
    $pdo = getDB();
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name IN (?, ?)
    ');
    $stmt->execute(['company_subscriptions', 'subscription_plans']);
    if ((int) $stmt->fetchColumn() !== 2) {
        return null;
    }

    $stmt = $pdo->prepare('
        SELECT sp.limite_profissionais
        FROM company_subscriptions cs
        JOIN subscription_plans sp ON sp.id = cs.plan_id
        WHERE cs.company_id = ? AND cs.status = "ativa"
        LIMIT 1
    ');
    $stmt->execute([$companyId]);
    $limite = $stmt->fetchColumn();

    return $limite === false || $limite === null ? null : (int) $limite;
}

function companyIdDoOwner(): int
{
    iniciarSessao();
    return (int) ($_SESSION['company_id'] ?? 0);
}

function loginMaster(string $email, string $senha): bool
{
    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT id, codigo, nome, email, senha_hash FROM master_users WHERE email = ? LIMIT 1');
    $stmt->execute([trim($email)]);
    $master = $stmt->fetch();

    if (!$master || !password_verify($senha, $master['senha_hash'])) {
        return false;
    }

    renovarSessaoAposLogin();
    $_SESSION['tipo'] = 'master';
    $_SESSION['master_id'] = (int) $master['id'];
    $_SESSION['codigo_master'] = $master['codigo'];
    $_SESSION['nome'] = $master['nome'];

    return true;
}

function logout(): void
{
    iniciarSessao();
    $destino = ($_SESSION['tipo'] ?? '') === 'master'
        ? '/master/login.php'
        : (($_SESSION['tipo'] ?? '') === 'profissional' ? '/profissional/login.php' : '/owner/login.php');

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $parametros = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $parametros['path'],
            $parametros['domain'],
            $parametros['secure'],
            $parametros['httponly']
        );
    }

    session_destroy();
    header('Location: ' . $destino);
    exit;
}
