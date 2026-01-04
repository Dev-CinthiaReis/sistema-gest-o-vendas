<?php
session_start();
if (!isset($_SESSION['usuario_id'])) { header("Location: login.php"); exit; }
include 'db.php';

// --- CONSULTAS SQL PARA O DASHBOARD ---

// 1. Totais (Cards)
$hoje = date('Y-m-d');
$mes_atual = date('m');
$ano_atual = date('Y');

// Vendas Hoje
$sql_hoje = "SELECT SUM(total_venda) as total FROM vendas_cabecalho WHERE DATE(data_venda) = '$hoje'";
$total_hoje = $conn->query($sql_hoje)->fetch_assoc()['total'] ?? 0;

// Vendas Mês
$sql_mes = "SELECT SUM(total_venda) as total FROM vendas_cabecalho WHERE MONTH(data_venda) = '$mes_atual' AND YEAR(data_venda) = '$ano_atual'";
$total_mes = $conn->query($sql_mes)->fetch_assoc()['total'] ?? 0;

// Total de Pedidos (Mês)
$sql_pedidos = "SELECT COUNT(*) as qtd FROM vendas_cabecalho WHERE MONTH(data_venda) = '$mes_atual'";
$qtd_pedidos = $conn->query($sql_pedidos)->fetch_assoc()['qtd'] ?? 0;

// 2. Gráfico: Vendas últimos 7 dias
$dias = [];
$vendas_dias = [];
for ($i = 6; $i >= 0; $i--) {
    $data_loop = date('Y-m-d', strtotime("-$i days"));
    $sql_graf = "SELECT SUM(total_venda) as total FROM vendas_cabecalho WHERE DATE(data_venda) = '$data_loop'";
    $res_graf = $conn->query($sql_graf)->fetch_assoc()['total'] ?? 0;
    
    $dias[] = date('d/m', strtotime($data_loop)); // Rótulo (ex: 12/05)
    $vendas_dias[] = $res_graf; // Valor
}

// 3. Gráfico: Formas de Pagamento (Mês Atual)
$sql_pgto = "SELECT forma_pagamento, COUNT(*) as qtd FROM vendas_cabecalho WHERE MONTH(data_venda) = '$mes_atual' GROUP BY forma_pagamento";
$res_pgto = $conn->query($sql_pgto);
$labels_pgto = [];
$dados_pgto = [];
while($row = $res_pgto->fetch_assoc()) {
    $labels_pgto[] = $row['forma_pagamento'];
    $dados_pgto[] = $row['qtd'];
}

// 4. Ranking: Top 5 Produtos (Geral)
$sql_top = "SELECT p.nome, SUM(vi.qtd) as total_qtd 
            FROM vendas_itens vi 
            JOIN produtos p ON vi.produto_id = p.id 
            GROUP BY vi.produto_id 
            ORDER BY total_qtd DESC LIMIT 5";
$res_top = $conn->query($sql_top);
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Gestão</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2>📊 Dashboard Gerencial</h2>
            <div>
                <a href="vendas.php" class="btn btn-custom-secondary btn-sm me-2">Ir para Vendas</a>
                <a href="produtos.php" class="btn btn-outline-light btn-sm">Produtos</a>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card p-3 border-info text-center">
                    <h6 class="text-muted">Vendas Hoje</h6>
                    <h3 class="text-info">R$ <?= number_format($total_hoje, 2, ',', '.') ?></h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 border-success text-center">
                    <h6 class="text-muted">Vendas no Mês</h6>
                    <h3 class="text-success">R$ <?= number_format($total_mes, 2, ',', '.') ?></h3>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card p-3 border-warning text-center">
                    <h6 class="text-muted">Pedidos (Mês)</h6>
                    <h3 class="text-warning"><?= $qtd_pedidos ?></h3>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-8">
                <div class="card p-4 h-100">
                    <h5 class="text-white mb-4">📈 Evolução (Últimos 7 Dias)</h5>
                    <canvas id="graficoEvolucao"></canvas>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card p-4 h-100">
                    <h5 class="text-white mb-4">💳 Pagamentos (Qtd)</h5>
                    <div style="max-width: 250px; margin: 0 auto;">
                        <canvas id="graficoPgto"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mt-4">
            <div class="col-12">
                <div class="card p-4">
                    <h5 class="text-white mb-3">🏆 Top 5 Produtos Mais Vendidos</h5>
                    <div class="table-responsive">
                        <table class="table table-dark table-striped mb-0">
                            <thead><tr><th>Rank</th><th>Produto</th><th class="text-end">Qtd Vendida</th></tr></thead>
                            <tbody>
                                <?php 
                                $rank = 1;
                                if($res_top->num_rows > 0):
                                while($row = $res_top->fetch_assoc()): ?>
                                <tr>
                                    <td>#<?= $rank++ ?></td>
                                    <td><?= $row['nome'] ?></td>
                                    <td class="text-end fw-bold text-success"><?= $row['total_qtd'] ?> un</td>
                                </tr>
                                <?php endwhile; else: ?>
                                <tr><td colspan="3" class="text-center text-muted">Sem dados ainda...</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <script>
        // Cores do tema
        Chart.defaults.color = '#e0e0e0';
        Chart.defaults.borderColor = '#444';

        // 1. Config Gráfico Evolução
        const ctx1 = document.getElementById('graficoEvolucao');
        new Chart(ctx1, {
            type: 'line',
            data: {
                labels: <?= json_encode($dias) ?>,
                datasets: [{
                    label: 'Vendas (R$)',
                    data: <?= json_encode($vendas_dias) ?>,
                    borderColor: '#00d2ff',
                    backgroundColor: 'rgba(0, 210, 255, 0.1)',
                    borderWidth: 2,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } }
            }
        });

        // 2. Config Gráfico Pagamentos
        const ctx2 = document.getElementById('graficoPgto');
        new Chart(ctx2, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($labels_pgto) ?>,
                datasets: [{
                    data: <?= json_encode($dados_pgto) ?>,
                    backgroundColor: ['#38ef7d', '#00d2ff', '#f7b731', '#ff4b4b'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom' } }
            }
        });
    </script>
</body>
</html>