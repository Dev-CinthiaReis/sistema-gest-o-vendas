<?php
session_start();
include 'db.php';
$erro = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];
    $senha = $_POST['senha'];

    $stmt = $conn->prepare("SELECT id, senha FROM usuarios WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($row = $result->fetch_assoc()) {
        if (password_verify($senha, $row['senha'])) {
            $_SESSION['usuario_id'] = $row['id'];
            $_SESSION['usuario_email'] = $email;
            session_regenerate_id(true); 
            header("Location: vendas.php");
            exit;
        } else {
            $erro = "Senha incorreta!";
        }
    } else {
        $erro = "Usuário não encontrado!";
    }
}
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistema de Vendas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>
        body { display: flex; align-items: center; justify-content: center; height: 100vh; }
        .login-card { width: 100%; max-width: 400px; padding: 2rem; }
    </style>
</head>
<body>
    <div class="card login-card shadow-lg">
        <h3 class="text-center mb-4">🔐 Acesso Restrito</h3>
        <?php if($erro): ?>
            <div class="alert alert-danger text-center p-2"><?= $erro ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="mb-3">
                <label class="form-label text-white">E-mail</label>
                <input type="email" name="email" class="form-control" placeholder="admin@sistema.com" required>
            </div>
            <div class="mb-4">
                <label class="form-label text-white">Senha</label>
                <input type="password" name="senha" class="form-control" placeholder="******" required>
            </div>
            <button type="submit" class="btn btn-custom-primary w-100 py-2 mb-3">ENTRAR</button>
            
            <div class="d-flex justify-content-between small">
                <a href="esqueci_senha.php" class="text-muted text-decoration-none">Esqueci a senha</a>
                <a href="cadastro.php" class="text-white text-decoration-none fw-bold">Criar conta</a>
            </div>
        </form>
    </div>
</body>
</html>