<?php
session_start();
include 'db.php';
$erro = "";
$sucesso = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $senha = $_POST['senha'];
    $confirma = $_POST['confirma_senha'];

    // Verifica se senhas batem
    if ($senha !== $confirma) {
        $erro = "As senhas não coincidem!";
    } else {
        // Verifica se email já existe
        $stmt = $conn->prepare("SELECT id FROM usuarios WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $erro = "E-mail já cadastrado!";
        } else {
            // Cria usuário
            $senha_hash = password_hash($senha, PASSWORD_DEFAULT);
            $stmt = $conn->prepare("INSERT INTO usuarios (email, senha) VALUES (?, ?)");
            $stmt->bind_param("ss", $email, $senha_hash);
            
            if ($stmt->execute()) {
                $sucesso = "Cadastro realizado! <a href='login.php' class='text-info fw-bold'>Faça Login aqui.</a>";
            } else {
                $erro = "Erro ao cadastrar: " . $conn->error;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cadastro - Sistema</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>body { display: flex; align-items: center; justify-content: center; min-height: 100vh; }</style>
</head>
<body>
    <div class="card login-card shadow-lg" style="max-width: 400px; width: 100%;">
        <h3 class="text-center mb-4 text-white">✨ Novo Usuário</h3>
        
        <?php if($erro): ?><div class="alert alert-danger p-2 text-center"><?= $erro ?></div><?php endif; ?>
        <?php if($sucesso): ?><div class="alert alert-success p-2 text-center"><?= $sucesso ?></div><?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label text-white">E-mail</label>
                <input type="email" name="email" class="form-control" required placeholder="seu@email.com">
            </div>
            <div class="mb-3">
                <label class="form-label text-white">Senha</label>
                <input type="password" name="senha" class="form-control" required placeholder="******">
            </div>
            <div class="mb-4">
                <label class="form-label text-white">Confirmar Senha</label>
                <input type="password" name="confirma_senha" class="form-control" required placeholder="******">
            </div>
            <button type="submit" class="btn btn-custom-success w-100 py-2 mb-3">CADASTRAR</button>
            <div class="text-center">
                <a href="login.php" class="text-muted text-decoration-none small">Já tem conta? Entrar</a>
            </div>
        </form>
    </div>
</body>
</html>