<?php
require_once __DIR__ . '/../includes/auth.php';
exigirMaster();

$pdo = getDB();

$filtroCompany = isset($_GET['company_id']) ? (int) $_GET['company_id'] : 0;

$sql = '
    SELECT s.*, c.nome_fantasia
    FROM servicos s
    JOIN companies c ON c.id = s.company_id
';
$params = [];
if ($filtroCompany > 0) {
    $sql .= ' WHERE s.company_id = ?';
    $params[] = $filtroCompany;
}
$sql .= ' ORDER BY c.nome_fantasia, s.nome';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$servicos = $stmt->fetchAll();

$empresas = $pdo->query('SELECT id, nome_fantasia FROM companies ORDER BY nome_fantasia')->fetchAll();
$masterCurrentPage = 'servicos';
$masterPageTitle = 'Serviços';
$masterPageSubtitle = 'Consulte o catálogo de serviços por empresa.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Serviços · Painel Master</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
  body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
</style>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="app-theme app-master bg-slate-50 min-h-screen text-slate-800">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">

    <!-- Filtro -->
    <form method="GET" class="bg-white rounded-xl border border-slate-200 p-4 flex items-center gap-3">
      <label class="text-sm text-slate-600 font-medium">Empresa</label>
      <select name="company_id" onchange="this.form.submit()"
        class="border border-slate-200 rounded-lg px-3 py-2 text-sm text-slate-700 focus:outline-none focus:ring-2 focus:ring-purple-500 focus:border-purple-500">
        <option value="0">Todas as empresas</option>
        <?php foreach ($empresas as $e): ?>
          <option value="<?= (int) $e['id'] ?>" <?= $filtroCompany === (int) $e['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($e['nome_fantasia']) ?>
          </option>
        <?php endforeach; ?>
      </select>
      <span class="text-xs text-slate-400 ml-auto"><?= count($servicos) ?> resultado(s)</span>
    </form>

    <!-- Tabela -->
    <section class="bg-white rounded-xl border border-slate-200 overflow-hidden">
      <?php if (empty($servicos)): ?>
        <div class="p-10 text-center">
          <p class="text-sm text-slate-400">Nenhum serviço encontrado.</p>
        </div>
      <?php else: ?>
        <table class="w-full text-sm">
          <thead class="bg-slate-50 border-b border-slate-200">
            <tr class="text-left text-slate-500">
              <th class="py-3 px-5 font-medium">Empresa</th>
              <th class="py-3 px-5 font-medium">Serviço</th>
              <th class="py-3 px-5 font-medium">Duração</th>
              <th class="py-3 px-5 font-medium">Preço</th>
              <th class="py-3 px-5 font-medium">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($servicos as $s): ?>
              <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50 transition">
                <td class="py-3 px-5 font-medium text-slate-800"><?= htmlspecialchars($s['nome_fantasia']) ?></td>
                <td class="py-3 px-5 text-slate-600"><?= htmlspecialchars($s['nome']) ?></td>
                <td class="py-3 px-5 text-slate-500"><?= (int) $s['duracao_min'] ?> min</td>
                <td class="py-3 px-5 text-slate-600">R$ <?= number_format((float) $s['preco'], 2, ',', '.') ?></td>
                <td class="py-3 px-5">
                  <?php if ($s['status'] === 'ativo'): ?>
                    <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-green-50 text-green-700">Ativo</span>
                  <?php else: ?>
                    <span class="px-2.5 py-1 rounded-full text-xs font-medium bg-slate-100 text-slate-500"><?= htmlspecialchars($s['status']) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </section>

  </main>

</body>
</html>
