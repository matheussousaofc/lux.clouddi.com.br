<?php
$plano = $_GET['plano'] ?? null;
$id = is_string($plano) ? filter_var($plano, FILTER_VALIDATE_INT) : false;
$query = $id !== false && $id > 0 ? '?plano=' . $id : '';
header('Location: /owner/assinatura.php' . $query . '#opcoes');
exit;
