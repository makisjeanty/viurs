<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo 'Método não permitido.';
    exit;
}

// Honeypot anti-spam
$honeypot = trim((string)($_POST['_gotcha'] ?? ''));
if ($honeypot !== '') {
    header('Location: /contato?enviado=1', true, 303);
    exit;
}

$sanitizeSingleLine = static function (string $value): string {
    return trim(str_replace(["\r", "\n"], ' ', $value));
};

$nome = $sanitizeSingleLine((string)($_POST['nome'] ?? ''));
$email = strtolower($sanitizeSingleLine((string)($_POST['email'] ?? '')));
$assunto = $sanitizeSingleLine((string)($_POST['assunto'] ?? 'Contato pelo portal'));
$mensagem = trim((string)($_POST['mensagem'] ?? ''));

$nomeLen = function_exists('mb_strlen') ? mb_strlen($nome) : strlen($nome);
$assuntoLen = function_exists('mb_strlen') ? mb_strlen($assunto) : strlen($assunto);
$mensagemLen = function_exists('mb_strlen') ? mb_strlen($mensagem) : strlen($mensagem);

if (
    $nomeLen < 2 || $nomeLen > 120 ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    $assuntoLen < 2 || $assuntoLen > 150 ||
    $mensagemLen < 10 || $mensagemLen > 5000
) {
    header('Location: /contato?erro=1', true, 303);
    exit;
}

// Bloqueio extra contra header injection
if (preg_match('/[\r\n]/', $email) === 1 || preg_match('/[\r\n]/', $nome) === 1 || preg_match('/[\r\n]/', $assunto) === 1) {
    header('Location: /contato?erro=1', true, 303);
    exit;
}

$ipHash = viurs_ip_hash();
$userAgent = substr(trim((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255);

try {
    $db = viurs_get_db();

    // Rate limit: máximo 5 mensagens a cada 15 minutos por IP
    $rateStmt = $db->prepare(
        "SELECT COUNT(*) FROM contact_messages WHERE ip_hash = :ip_hash AND created_at >= datetime('now', '-15 minutes')"
    );
    $rateStmt->execute([':ip_hash' => $ipHash]);
    if ((int)$rateStmt->fetchColumn() >= 5) {
        header('Location: /contato?erro=limite', true, 303);
        exit;
    }

    $insertStmt = $db->prepare(
        'INSERT INTO contact_messages (nome, email, assunto, mensagem, ip_hash, user_agent, email_sent, status)
         VALUES (:nome, :email, :assunto, :mensagem, :ip_hash, :user_agent, 0, :status)'
    );
    $insertStmt->execute([
        ':nome' => $nome,
        ':email' => $email,
        ':assunto' => $assunto,
        ':mensagem' => $mensagem,
        ':ip_hash' => $ipHash,
        ':user_agent' => $userAgent,
        ':status' => 'novo',
    ]);

    $messageId = (int)$db->lastInsertId();
} catch (Throwable $e) {
    header('Location: /contato?erro=1', true, 303);
    exit;
}

$toEmail = getenv('CONTACT_TO_EMAIL') ?: 'contato@viurs.com.br';
if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
    $toEmail = 'contato@viurs.com.br';
}

$subject = '[ViuRS Contato] ' . $assunto;
$encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

$body = "Nova mensagem enviada pelo formulário do ViuRS (#{$messageId})\n"
    . "--------------------------------------------------\n"
    . "Nome: {$nome}\n"
    . "E-mail: {$email}\n"
    . "Assunto: {$assunto}\n"
    . "Data/Hora: " . date('d/m/Y H:i:s') . "\n"
    . "--------------------------------------------------\n\n"
    . $mensagem . "\n";

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ViuRS Portal <' . $toEmail . '>',
    'Reply-To: ' . $nome . ' <' . $email . '>',
    'X-Mailer: PHP/' . phpversion(),
];

$sent = @mail($toEmail, $encodedSubject, $body, implode("\r\n", $headers));
if ($sent && isset($db, $messageId) && $messageId > 0) {
    try {
        $upd = $db->prepare('UPDATE contact_messages SET email_sent = 1 WHERE id = :id');
        $upd->execute([':id' => $messageId]);
    } catch (Throwable $e) {
        // Mensagem já persistida no SQLite; não bloquear resposta
    }
}

header('Location: /contato?enviado=1', true, 303);
exit;
