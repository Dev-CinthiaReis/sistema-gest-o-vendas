<?php
include 'db.php';
$msg = "";
$token_valido = false;

// Valida se o link tem token e email
if (isset($_GET['token']) && isset($_GET['email'])) {
    $token = $_GET['token'];
    $email = $_GET['email'];
    $agora = date('Y-m-d H:i:s');

    // Verifica se o token é válido e não expirou
    $stmt = $conn->prepare("SELECT id FROM usuarios WHERE email = ? AND token_reset = ? AND data_token > ?");
    $stmt->bind_param("sss", $email, $token, $agora);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        $token_valido = true;
    } else {
        $msg = "<div class='alert alert-danger'>Link inválido ou expirado! Solicite novamente.</div>";
    }
}

// Processa a troca de senha
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nova_senha = $_POST['senha'];
    $confirma = $_POST['confirma'];
    $email_post = $_POST['email_hidden'];

    if ($nova_senha === $confirma) {
        $senha_hash = password_hash($nova_senha, PASSWORD_DEFAULT);
        
        // Atualiza senha e limpa o token
        $stmt = $conn->prepare("UPDATE usuarios SET senha = ?, token_reset = NULL, data_token = NULL WHERE email = ?");
        $stmt->bind_param("ss", $senha_hash, $email_post);
        
        if ($stmt->execute()) {
            $msg = "<div class='alert alert-success'>Senha alterada com sucesso! <br> <a href='login.php' class='fw-bold'>Faça Login agora.</a></div>";
            $token_valido = false; // Esconde o formulário
        }
    } else {
        $msg = "<div class='alert alert-warning'>As senhas não conferem.</div>";
        $token_valido = true; // Mantém formulário
        $email = $email_post; // Mantém email para retry
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nova Senha</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>body { display: flex; align-items: center; justify-content: center; min-height: 100vh; }</style>
</head>
<body>
    <div class="card login-card shadow-lg" style="max-width: 400px; width: 100%;">
        <h3 class="text-center mb-4 text-white">🔑 Nova Senha</h3>
        <?= $msg ?>

        <?php if ($token_valido): ?>
        <form method="POST">
            <input type="hidden" name="email_hidden" value="<?= $email ?>">
            <div class="mb-3">
                <label class="form-label text-white">Nova Senha</label>
                <input type="password" name="senha" class="form-control" required minlength="4">
            </div>
            <div class="mb-4">
                <label class="form-label text-white">Confirmar Nova Senha</label>
                <input type="password" name="confirma" class="form-control" required minlength="4">
            </div>
            <button type="submit" class="btn btn-custom-success w-100 py-2">SALVAR SENHA</button>
        </form>
        <?php endif; ?>
        
        <?php if (!$token_valido && empty($msg)): ?>
            <div class="text-center">
                <a href="login.php" class="btn btn-outline-light">Ir para Login</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>