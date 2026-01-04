<?php
session_start();
if (!isset($_SESSION['usuario_id'])) { header("Location: login.php"); exit; }
include 'db.php';

$msg = ""; 
$dados_cupom = null;

// --- ABRIR CAIXA (Protegido) ---
if (isset($_POST['acao']) && $_POST['acao'] == 'abrir_caixa') {
    $saldo_inicial = $_POST['saldo_inicial'];
    // Usando Prepared Statement para evitar manipulação do saldo
    $stmt = $conn->prepare("INSERT INTO caixas (saldo_inicial, status) VALUES (?, 'aberto')");
    $stmt->bind_param("d", $saldo_inicial);
    $stmt->execute();
    header("Location: vendas.php"); exit;
}

// --- VERIFICAR CAIXA ---
$consulta_caixa = $conn->query("SELECT * FROM caixas WHERE status = 'aberto' ORDER BY id DESC LIMIT 1");
$caixa_atual = $consulta_caixa->fetch_assoc();
$caixa_aberto = ($caixa_atual) ? true : false;

// --- FECHAR CAIXA (Protegido) ---
if (isset($_POST['acao']) && $_POST['acao'] == 'fechar_caixa' && $caixa_aberto) {
    $caixa_id = $caixa_atual['id'];
    
    // Consulta segura
    $stmt = $conn->prepare("SELECT SUM(total_venda) as t FROM vendas_cabecalho WHERE caixa_id = ?");
    $stmt->bind_param("i", $caixa_id);
    $stmt->execute();
    $total_vendas = $stmt->get_result()->fetch_assoc()['t'] ?? 0;
    
    // Resumo
    $stmt_det = $conn->prepare("SELECT forma_pagamento, SUM(total_venda) as subtotal FROM vendas_cabecalho WHERE caixa_id = ? GROUP BY forma_pagamento");
    $stmt_det->bind_param("i", $caixa_id);
    $stmt_det->execute();
    $res_det = $stmt_det->get_result();
    
    $resumo = "";
    while($row = $res_det->fetch_assoc()) {
        $resumo .= "<li>" . htmlspecialchars($row['forma_pagamento']) . ": R$ " . number_format($row['subtotal'], 2, ',', '.') . "</li>";
    }
    
    $saldo_final = $caixa_atual['saldo_inicial'] + $total_vendas;
    
    // Update seguro
    $stmt_up = $conn->prepare("UPDATE caixas SET data_fechamento = NOW(), saldo_final = ?, status = 'fechado' WHERE id = ?");
    $stmt_up->bind_param("di", $saldo_final, $caixa_id);
    $stmt_up->execute();

    $msg = "<div class='alert alert-primary'>🔒 Caixa Fechado! Total: R$ " . number_format($total_vendas, 2) . "<hr><ul>$resumo</ul></div>";
    $caixa_aberto = false;
}

// --- PROCESSAR VENDA / CARRINHO (Altamente Protegido) ---
if (isset($_POST['acao']) && $_POST['acao'] == 'finalizar_venda' && $caixa_aberto) {
    $pgto = $_POST['forma_pagamento'];
    $carrinho = json_decode($_POST['carrinho_json'], true);
    
    if (!empty($carrinho) && is_array($carrinho)) {
        $total_geral = 0;
        $estoque_ok = true;
        
        // 1. Validação de Estoque (Item por Item)
        foreach ($carrinho as $item) {
            $id_prod = (int)$item['id']; // Cast para inteiro por segurança
            $stmt = $conn->prepare("SELECT preco, quantidade FROM produtos WHERE id = ?");
            $stmt->bind_param("i", $id_prod);
            $stmt->execute();
            $prod = $stmt->get_result()->fetch_assoc();
            
            if (!$prod || $prod['quantidade'] < $item['qtd']) { 
                $estoque_ok = false; break; 
            }
            $total_geral += ($prod['preco'] * $item['qtd']);
        }
        
        if ($estoque_ok) {
            // 2. Salvar Cabeçalho da Venda
            $stmt = $conn->prepare("INSERT INTO vendas_cabecalho (total_venda, forma_pagamento, caixa_id, usuario_id) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("dsii", $total_geral, $pgto, $caixa_atual['id'], $_SESSION['usuario_id']);
            $stmt->execute();
            $venda_id = $stmt->insert_id;
            
            // 3. Salvar Itens e Baixar Estoque (Loop Seguro)
            foreach ($carrinho as $item) {
                $id_prod = (int)$item['id'];
                $qtd = (int)$item['qtd'];
                
                // Pega preço atualizado do banco (nunca confie no preço vindo do JS)
                $stmt_p = $conn->prepare("SELECT preco FROM produtos WHERE id = ?");
                $stmt_p->bind_param("i", $id_prod);
                $stmt_p->execute();
                $preco_real = $stmt_p->get_result()->fetch_assoc()['preco'];
                
                $subtotal = $preco_real * $qtd;
                
                // Insere item
                $stmt_item = $conn->prepare("INSERT INTO vendas_itens (venda_id, produto_id, qtd, preco_unitario, subtotal) VALUES (?, ?, ?, ?, ?)");
                $stmt_item->bind_param("iiidd", $venda_id, $id_prod, $qtd, $preco_real, $subtotal);
                $stmt_item->execute();
                
                // Baixa estoque
                $stmt_bx = $conn->prepare("UPDATE produtos SET quantidade = quantidade - ? WHERE id = ?");
                $stmt_bx->bind_param("ii", $qtd, $id_prod);
                $stmt_bx->execute();
            }
            
            $dados_cupom = [
                'id_venda' => $venda_id,
                'data' => date('d/m/Y H:i'),
                'total' => $total_geral,
                'pagamento' => $pgto,
                'itens' => $carrinho
            ];
            
            $msg = "<div class='alert alert-success d-flex justify-content-between align-items-center'><span>✅ Venda #$venda_id realizada com sucesso!</span> <button onclick='window.print()' class='btn btn-light btn-sm fw-bold'>🖨️ IMPRIMIR</button></div>";
        } else {
            $msg = "<div class='alert alert-danger'>🚫 Erro: Um ou mais produtos sem estoque suficiente!</div>";
        }
    }
}

// Consultas de visualização
$produtos = $conn->query("SELECT * FROM produtos WHERE quantidade > 0 ORDER BY nome ASC");
$historico = null;
$parcial = 0;

if ($caixa_aberto) {
    // Busca histórico seguro
    $stmt_hist = $conn->prepare("SELECT * FROM vendas_cabecalho WHERE caixa_id = ? ORDER BY id DESC");
    $stmt_hist->bind_param("i", $caixa_atual['id']);
    $stmt_hist->execute();
    $historico = $stmt_hist->get_result();

    // Busca parcial seguro
    $stmt_parc = $conn->prepare("SELECT SUM(total_venda) as t FROM vendas_cabecalho WHERE caixa_id = ?");
    $stmt_parc->bind_param("i", $caixa_atual['id']);
    $stmt_parc->execute();
    $parcial = $stmt_parc->get_result()->fetch_assoc()['t'] ?? 0;
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PDV - Carrinho</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>#painel-pix { display: none; } .qr-box img { max-width: 100%; }</style>
</head>
<body>
    
    <div class="container py-4">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h2>🛒 Frente de Caixa</h2>
            <div class="d-flex align-items-center flex-wrap gap-2">
                
                <span class="d-none d-md-inline-block me-3 px-3 py-1 rounded-pill border border-info text-info fw-bold small shadow-sm">
                    <i class="fa-solid fa-circle-user me-1"></i> 
                    <?= htmlspecialchars($_SESSION['usuario_email']) ?>
                </span>
                
                <a href="dashboard.php" class="btn btn-outline-info btn-sm">📊 Dash</a>
                <a href="produtos.php" class="btn btn-custom-secondary btn-sm">Produtos</a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">Sair</a>
            </div>
        </div>
        
        <?= $msg ?>

        <?php if (!$caixa_aberto): ?>
            <div class="card p-5 text-center bg-dark border-danger">
                <h3 class="text-danger">🔴 Caixa Fechado</h3>
                <form method="POST" class="mt-3">
                    <input type="hidden" name="acao" value="abrir_caixa">
                    <input type="number" step="0.01" name="saldo_inicial" class="form-control d-inline-block w-auto" placeholder="Fundo de Troco" required>
                    <button class="btn btn-primary">ABRIR CAIXA</button>
                </form>
            </div>
        <?php else: ?>
            
            <div class="row mb-3">
                <div class="col-md-8">
                     <div class="alert alert-info py-2"><strong>Caixa Aberto</strong> | Total Dia: <strong>R$ <?= number_format($parcial, 2, ',', '.') ?></strong></div>
                </div>
                <div class="col-md-4 text-end">
                    <form method="POST" onsubmit="return confirm('Fechar o dia?');"><input type="hidden" name="acao" value="fechar_caixa"><button class="btn btn-danger btn-sm w-100">FECHAR CAIXA 🔒</button></form>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-5">
                    <div class="card p-3 h-100">
                        <h5 class="text-white mb-3">🔎 Adicionar Item</h5>
                        <div class="mb-3">
                            <label class="form-label">Produto</label>
                            <select id="sel_produto" class="form-select form-select-lg">
                                <option value="" data-preco="0">Selecione...</option>
                                <?php $produtos->data_seek(0); while($p = $produtos->fetch_assoc()): ?>
                                    <option value="<?= $p['id'] ?>" data-preco="<?= $p['preco'] ?>" data-nome="<?= htmlspecialchars($p['nome']) ?>">
                                        <?= htmlspecialchars($p['nome']) ?> | R$ <?= $p['preco'] ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label">Qtd</label>
                                <input type="number" id="inp_qtd" class="form-control form-control-lg text-center" value="1" min="1">
                            </div>
                            <div class="col-6 d-flex align-items-end">
                                <button type="button" onclick="adicionarAoCarrinho()" class="btn btn-custom-success w-100 btn-lg shadow-sm" style="padding: 12px;">➕ ADD</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-7">
                    <div class="card p-3 h-100 border-primary">
                        <h5 class="text-white d-flex justify-content-between">
                            <span>🛒 Lista de Compras</span>
                            <span id="total_carrinho_display" class="text-warning">R$ 0,00</span>
                        </h5>
                        
                        <div class="table-responsive mb-3" style="max-height: 250px; overflow-y: auto; border: 1px solid #333; border-radius: 10px;">
                            <table class="table table-dark table-sm mb-0">
                                <thead><tr><th>Item</th><th class="text-center">Qtd</th><th class="text-end">Subtotal</th><th></th></tr></thead>
                                <tbody id="lista_carrinho">
                                    <tr><td colspan="4" class="text-center text-muted py-4">Carrinho vazio...</td></tr>
                                </tbody>
                            </table>
                        </div>

                        <form method="POST" id="form_venda">
                            <input type="hidden" name="acao" value="finalizar_venda">
                            <input type="hidden" name="carrinho_json" id="carrinho_json"> 
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label small">Forma de Pagamento</label>
                                    <select name="forma_pagamento" id="pagamento" class="form-select" onchange="verificarPix()">
                                        <option value="Dinheiro">💵 Dinheiro</option>
                                        <option value="Cartão de Crédito">💳 Crédito</option>
                                        <option value="Cartão de Débito">💳 Débito</option>
                                        <option value="PIX">💠 PIX</option>
                                    </select>
                                </div>
                                <div class="col-md-6 d-flex align-items-end">
                                    <button type="button" onclick="submeterVenda()" class="btn btn-custom-primary w-100 fw-bold py-2">✅ FINALIZAR VENDA</button>
                                </div>
                            </div>
                        </form>
                        
                        <div id="painel-pix" class="text-center mt-2 pt-2 border-top border-secondary">
                            <small class="text-info">Total PIX: <span id="valor-pix">R$ 0,00</span></small> <br>
                            <img id="img-qrcode" src="" width="120" class="mt-1 rounded">
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-lg mt-4">
                <div class="card-header bg-dark text-white border-bottom border-secondary">📜 Histórico de Vendas (Hoje)</div>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>ID</th><th>Hora</th><th>Total</th><th>Pgto</th></tr></thead>
                        <tbody>
                            <?php if ($historico && $historico->num_rows > 0): while($v = $historico->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= $v['id'] ?></td>
                                <td><?= date('H:i', strtotime($v['data_venda'])) ?></td>
                                <td class="text-success fw-bold">R$ <?= number_format($v['total_venda'], 2, ',', '.') ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($v['forma_pagamento']) ?></span></td>
                            </tr>
                            <?php endwhile; else: ?><tr><td colspan="4" class="text-center text-muted py-3">Nenhuma venda registrada ainda.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div> 

    <?php if ($dados_cupom): ?>
    <div id="area-impressao">
        <div class="cupom-wrapper">
            <div class="cupom-header">
                <h3>MINHA LOJA</h3>
                <p>CNPJ: 00.000.000/0001-00</p>
                <p><small>Venda #<?= $dados_cupom['id_venda'] ?> - <?= $dados_cupom['data'] ?></small></p>
            </div>
            <div class="cupom-body">
                <div class="cupom-row" style="border-bottom: 1px dashed #000; font-weight: bold;">
                    <span>QTD x ITEM</span> <span>VALOR</span>
                </div>
                <?php foreach ($dados_cupom['itens'] as $item): 
                    $sub = $item['qtd'] * $item['preco_unitario'];
                ?>
                <div class="cupom-row">
                    <span><?= $item['qtd'] ?>x <?= htmlspecialchars($item['nome']) ?></span>
                    <span>R$ <?= number_format($item['sub_total'], 2, ',', '.') ?></span>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="cupom-footer" style="border-top: 1px dashed #000; margin-top: 10px;">
                <div class="cupom-row" style="font-size: 16px; font-weight: bold;">
                    <span>TOTAL</span>
                    <span>R$ <?= number_format($dados_cupom['total'], 2, ',', '.') ?></span>
                </div>
                <div class="cupom-row">
                    <span>Pagamento:</span>
                    <span><?= htmlspecialchars($dados_cupom['pagamento']) ?></span>
                </div>
                <br><p class="text-center">Obrigado pela preferência!</p>
            </div>
        </div>
    </div>
    <script>setTimeout(function() { window.print(); }, 500);</script>
    <?php endif; ?>

    <script>
        let carrinho = [];
        const MEU_PIX_CHAVE="000.000.000-00", MEU_NOME="SEU NOME", MINHA_CIDADE="SUA CIDADE"; 

        function adicionarAoCarrinho() {
            let sel = document.getElementById('sel_produto');
            let id = sel.value;
            if(!id) { alert("Selecione um produto!"); return; }
            
            let nome = sel.options[sel.selectedIndex].getAttribute('data-nome');
            let preco = parseFloat(sel.options[sel.selectedIndex].getAttribute('data-preco'));
            let qtd = parseInt(document.getElementById('inp_qtd').value);
            
            let existente = carrinho.find(i => i.id === id);
            if(existente) {
                existente.qtd += qtd;
                existente.sub_total = existente.qtd * preco;
            } else {
                carrinho.push({ id: id, nome: nome, qtd: qtd, preco_unitario: preco, sub_total: (qtd * preco) });
            }
            
            atualizarTabela();
            document.getElementById('inp_qtd').value = 1;
            sel.value = "";
        }

        function removerItem(index) {
            carrinho.splice(index, 1);
            atualizarTabela();
        }

        function atualizarTabela() {
            let tbody = document.getElementById('lista_carrinho');
            tbody.innerHTML = "";
            let total = 0;
            
            if(carrinho.length === 0) {
                tbody.innerHTML = "<tr><td colspan='4' class='text-center text-muted py-4'>Carrinho vazio...</td></tr>";
            } else {
                carrinho.forEach((item, index) => {
                    total += item.sub_total;
                    let tr = `<tr>
                        <td>${item.nome}</td>
                        <td class="text-center">${item.qtd}</td>
                        <td class="text-end">R$ ${item.sub_total.toFixed(2).replace('.',',')}</td>
                        <td class="text-end"><button onclick="removerItem(${index})" class="btn btn-sm btn-outline-danger py-0 px-2">x</button></td>
                    </tr>`;
                    tbody.innerHTML += tr;
                });
            }
            
            document.getElementById('total_carrinho_display').innerText = "R$ " + total.toLocaleString('pt-BR', {minimumFractionDigits: 2});
            verificarPix(total);
        }

        function submeterVenda() {
            if(carrinho.length === 0) { alert("O carrinho está vazio!"); return; }
            document.getElementById('carrinho_json').value = JSON.stringify(carrinho);
            document.getElementById('form_venda').submit();
        }
        
        function verificarPix(totalExterno = null) {
            let forma = document.getElementById('pagamento').value;
            let painel = document.getElementById('painel-pix');
            
            let total = totalExterno;
            if(total === null) {
                total = carrinho.reduce((acc, item) => acc + item.sub_total, 0);
            }

            if (forma === 'PIX' && total > 0) {
                painel.style.display = 'block';
                document.getElementById('valor-pix').innerText = "R$ " + total.toLocaleString('pt-BR', {minimumFractionDigits: 2});
                let payload = "00020101021126580014BR.GOV.BCB.PIX0114"+MEU_PIX_CHAVE+"520400005303986540"+total.toFixed(2).length+total.toFixed(2)+"5802BR5925"+MEU_NOME+"6009"+MINHA_CIDADE+"62070503***6304";
                document.getElementById('img-qrcode').src = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" + encodeURIComponent(payload);
            } else {
                painel.style.display = 'none';
            }
        }
    </script>
</body>
</html>