<?php
session_start();
if (!isset($_SESSION['usuario_id'])) { header("Location: login.php"); exit; }
include 'db.php';

// Inicializa variáveis
$id_editar = ""; $nome_editar = ""; $preco_editar = ""; $qtd_editar = ""; $modo_edicao = false;

// 1. EXCLUSÃO SEGURA
if (isset($_GET['excluir'])) {
    $id = $_GET['excluir'];
    // Correção: Usando prepare para evitar injeção via URL
    $stmt = $conn->prepare("DELETE FROM produtos WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: produtos.php"); 
    exit;
}

// 2. EDIÇÃO SEGURA
if (isset($_GET['editar'])) {
    $id = $_GET['editar'];
    $stmt = $conn->prepare("SELECT * FROM produtos WHERE id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $modo_edicao = true;
        $id_editar = $row['id'];
        $nome_editar = $row['nome'];
        $preco_editar = $row['preco'];
        $qtd_editar = $row['quantidade'];
    }
}

// 3. SALVAR (CRIAR OU ATUALIZAR) SEGURO
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $id = $_POST['id'];
    $nome = $_POST['nome'];
    $preco = $_POST['preco']; 
    $qtd = $_POST['qtd'];

    if (!empty($id)) {
        // UPDATE Seguro
        $stmt = $conn->prepare("UPDATE produtos SET nome=?, preco=?, quantidade=? WHERE id=?");
        $stmt->bind_param("sdii", $nome, $preco, $qtd, $id);
        $stmt->execute();
    } else {
        // INSERT Seguro
        $stmt = $conn->prepare("INSERT INTO produtos (nome, preco, quantidade) VALUES (?, ?, ?)");
        $stmt->bind_param("sdi", $nome, $preco, $qtd);
        $stmt->execute();
    }
    header("Location: produtos.php"); 
    exit;
}

$produtos = $conn->query("SELECT * FROM produtos ORDER BY id DESC");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0"> 
    <title>Gestão de Produtos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container py-5">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h2>📦 Estoque</h2>
            <div class="d-flex align-items-center gap-2">
                <span class="d-none d-md-inline-block me-3 px-3 py-1 rounded-pill border border-info text-info fw-bold small shadow-sm">
                    <i class="fa-solid fa-circle-user me-1"></i> 
                    <?= htmlspecialchars($_SESSION['usuario_email']) ?>
                </span>
                
                <a href="dashboard.php" class="btn btn-outline-info btn-sm">📊 Dash</a>
                <a href="vendas.php" class="btn btn-custom-secondary btn-sm">Ir para Vendas →</a>
                <a href="logout.php" class="btn btn-outline-danger btn-sm">Sair</a>
            </div>
        </div>
        
        <div class="card p-4 mb-5 border-<?php echo $modo_edicao ? 'warning' : 'default'; ?>">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="<?php echo $modo_edicao ? 'text-warning' : 'text-white'; ?>">
                    <?php echo $modo_edicao ? '✏️ Editando Produto #' . $id_editar : '✨ Novo Cadastro'; ?>
                </h5>
                <?php if ($modo_edicao): ?>
                    <a href="produtos.php" class="btn btn-sm btn-outline-light">Cancelar Edição</a>
                <?php endif; ?>
            </div>

            <form method="POST">
                <input type="hidden" name="id" value="<?= $id_editar ?>">

                <div class="row g-3">
                    <div class="col-12 col-md-5">
                        <label class="form-label">Nome do Produto</label>
                        <input type="text" name="nome" class="form-control" 
                               placeholder="Ex: Notebook Gamer" 
                               value="<?= htmlspecialchars($nome_editar) ?>" required>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label">Preço (R$)</label>
                        <input type="number" step="0.01" name="preco" class="form-control" 
                               placeholder="0,00" 
                               value="<?= $preco_editar ?>" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label">Qtd</label>
                        <input type="number" name="qtd" class="form-control" 
                               placeholder="0" 
                               value="<?= $qtd_editar ?>" required>
                    </div>
                    <div class="col-6 col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn <?php echo $modo_edicao ? 'btn-warning text-dark' : 'btn-custom-primary'; ?> w-100 fw-bold">
                            <?php echo $modo_edicao ? 'ATUALIZAR' : 'SALVAR'; ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <div class="card shadow-lg">
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nome do Produto</th>
                            <th>Preço Unitário</th>
                            <th>Estoque</th>
                            <th class="text-end">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $produtos->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= $row['id'] ?></td>
                            <td class="fw-bold"><?= htmlspecialchars($row['nome']) ?></td>
                            <td class="text-success fw-bold">R$ <?= number_format($row['preco'], 2, ',', '.') ?></td>
                            <td>
                                <span class="badge rounded-pill <?php echo $row['quantidade'] <= 5 ? 'bg-danger' : 'bg-secondary'; ?>">
                                    <?= $row['quantidade'] ?> un
                                </span>
                            </td>
                            <td class="text-end">
                                <a href="?editar=<?= $row['id'] ?>" class="btn btn-sm btn-outline-warning me-2" title="Editar">
                                    <i class="fa-solid fa-pen"></i>
                                </a>
                                <a href="?excluir=<?= $row['id'] ?>" 
                                   class="btn btn-sm btn-outline-danger" 
                                   title="Excluir"
                                   onclick="return confirm('Tem certeza que deseja excluir o produto: <?= htmlspecialchars($row['nome']) ?>?');">
                                    <i class="fa-solid fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>