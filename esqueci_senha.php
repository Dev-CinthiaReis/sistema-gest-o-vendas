<?php
session_start();
include 'db.php';
$msg = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = $_POST['email'];

    // Verifica se email existe
    $stmt = $conn->prepare("SELECT id FROM usuarios WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        // Gera Token Único e Data de Expiração (1 hora)
        $token = bin2hex(random_bytes(50));
        $data_expira = date('Y-m-d H:i:s', strtotime('+1 hour'));

        // Salva no banco
        $stmt = $conn->prepare("UPDATE usuarios SET token_reset = ?, data_token = ? WHERE email = ?");
        $stmt->bind_param("sss", $token, $data_expira, $email);
        $stmt->execute();

        // SIMULAÇÃO DE ENVIO DE EMAIL (Pois localhost não envia email real facilmente)
        $link = "http://localhost/sistema_vendas/redefinir.php?email=$email&token=$token";
        
        $msg = "<div class='alert alert-success'>
                    <strong>Simulação de E-mail:</strong><br>
                    Para redefinir sua senha, clique no link abaixo:<br>
                    <a href='$link' class='fw-bold text-dark'>REDEFINIR AGORA</a>
                </div>";
    } else {
        $msg = "<div class='alert alert-danger'>E-mail não encontrado!</div>";
    }
}
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Senha</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="style.css" rel="stylesheet">
    <style>body { display: flex; align-items: center; justify-content: center; min-height: 100vh; }</style>
</head>
<body>
    <div class="card login-card shadow-lg" style="max-width: 400px; width: 100%;">
        <h3 class="text-center mb-3 text-white">🔒 Recuperar Senha</h3>
        <p class="text-center text-muted small mb-4">Digite seu e-mail para receber o link.</p>
        
        <?= $msg ?>

        <form method="POST">
            <div class="mb-4">
                <label class="form-label text-white">E-mail Cadastrado</label>
                <input type="email" name="email" class="form-control" required placeholder="exemplo@email.com">
            </div>
            <button type="submit" class="btn btn-custom-primary w-100 py-2 mb-3">ENVIAR LINK</button>
            <div class="text-center">
                <a href="login.php" class="text-muted text-decoration-none small">← Voltar para Login</a>
            </div>
        </form>
    </div>
</body>
</html>