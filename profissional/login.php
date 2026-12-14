<?php
require_once __DIR__ . '/../includes/auth.php';

iniciarSessao();

// Os dois perfis compartilham o mesmo dashboard.
if (($_SESSION['tipo'] ?? '') === 'profissional') {
    header('Location: /owner/dashboard.php');
    exit;
}

$erro = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';

    if (!$email || !$senha) {
        $erro = 'Informe e-mail e senha.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare('
            SELECT p.*, c.nome_fantasia, c.ativo AS empresa_ativa,
                   c.status_mensalidade AS empresa_status_mensalidade
            FROM profissionais p
            JOIN companies c ON c.id = p.company_id
            WHERE p.email = ?
            LIMIT 1
        ');
        $stmt->execute([$email]);
        $prof = $stmt->fetch();

        if (!$prof || !password_verify($senha, $prof['senha_hash'])) {
            $erro = 'E-mail ou senha inválidos.';
        } elseif ($prof['status'] !== 'ativo') {
            $erro = 'Seu acesso está inativo. Fale com o responsável pelo estabelecimento.';
        } elseif (!(int) $prof['empresa_ativa']) {
            $erro = 'O estabelecimento está inativo.';
        } elseif ($prof['empresa_status_mensalidade'] !== 'ativa') {
            $erro = 'O acesso do estabelecimento está suspenso. Fale com o responsável.';
        } else {
            renovarSessaoAposLogin();
            $_SESSION['tipo']            = 'profissional';
            $_SESSION['profissional_id']  = $prof['id'];
            $_SESSION['codigo_profissional'] = $prof['codigo'];
            $_SESSION['company_id']       = $prof['company_id'];
            $_SESSION['nome']             = $prof['nome'];

            header('Location: /owner/dashboard.php');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Login do profissional · UPLY</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="app-theme app-auth bg-gray-50 min-h-screen flex items-center justify-center">

<div class="bg-white rounded-xl shadow p-8 w-full max-w-sm">
  <a class="auth-brand" href="/" aria-label="UPLY — página inicial">
    <img class="auth-brand__logo" src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY">
  </a>
  <h1 class="text-lg font-bold text-gray-800 mb-1">Acesso do profissional</h1>
  <p class="text-sm text-gray-500 mb-6">Entre com o e-mail e senha cadastrados pelo seu responsável.</p>

  <?php if ($erro): ?>
    <p class="text-sm text-red-600 bg-red-50 border border-red-200 rounded px-3 py-2 mb-4"><?= htmlspecialchars($erro) ?></p>
  <?php endif; ?>

  <form method="POST" class="space-y-4">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">E-mail</label>
      <input type="email" name="email" required class="w-full border rounded px-3 py-2 text-sm" autofocus>
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Senha</label>
      <input type="password" name="senha" required class="w-full border rounded px-3 py-2 text-sm">
    </div>
    <button type="submit" class="w-full bg-purple-600 text-white rounded py-2 text-sm font-medium hover:bg-purple-700">
      Entrar
    </button>
  </form>
</div>

</body>
</html>
