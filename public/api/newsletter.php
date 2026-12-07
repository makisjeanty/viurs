<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo 'Método não permitido.';
    exit;
}

$accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
$contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
$wantsJson = str_contains($accept, 'application/json') || str_contains($contentType, 'application/json');

$respond = static function (int $statusCode, bool $ok, string $status, string $message) use ($wantsJson): never {
    if ($wantsJson) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'ok' => $ok,
            'status' => $status,
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $target = $ok ? '/?newsletter=ok' : '/?newsletter=erro';
    header('Location: ' . $target, true, 303);
    exit;
};

$input = $_POST;
if (str_contains($contentType, 'application/json')) {
    $raw = file_get_contents('php://input');
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    if (is_array($decoded)) {
        $input = $decoded;
    }
}

$honeypot = trim((string)($input['_gotcha'] ?? ''));
if ($honeypot !== '') {
    $respond(200, true, 'subscribed', 'Inscrição confirmada! Você receberá os próximos destaques do ViuRS.');
}

$sanitizeSingleLine = static function (string $value): string {
    return trim(str_replace(["\r", "\n"], ' ', $value));
};

$email = strtolower($sanitizeSingleLine((string)($input['email'] ?? '')));
$nome = $sanitizeSingleLine((string)($input['nome'] ?? ''));
$cidadeRs = $sanitizeSingleLine((string)($input['cidade_rs'] ?? ''));
$origemRaw = strtolower($sanitizeSingleLine((string)($input['origem'] ?? 'site')));
$consentRaw = $input['lgpd_consent'] ?? false;

$allowedOrigins = ['home', 'guia', 'noticia', 'footer', 'site'];
$origem = in_array($origemRaw, $allowedOrigins, true) ? $origemRaw : 'site';

$hasConsent = $consentRaw === true || $consentRaw === 1 || in_array(strtolower((string)$consentRaw), ['1', 'true', 'on', 'sim'], true);

if (!$hasConsent) {
    $respond(400, false, 'consent_required', 'É necessário aceitar a Política de Privacidade para receber a newsletter.');
}

$emailLen = strlen($email);
if ($emailLen < 5 || $emailLen > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $respond(400, false, 'invalid_email', 'Informe um endereço de e-mail válido.');
}

if (function_exists('mb_substr')) {
    $nome = mb_substr($nome, 0, 100);
    $cidadeRs = mb_substr($cidadeRs, 0, 80);
} else {
    $nome = substr($nome, 0, 100);
    $cidadeRs = substr($cidadeRs, 0, 80);
}

$ipHash = viurs_ip_hash();

try {
    $db = viurs_get_db();

    // Rate limit: máximo 10 tentativas a cada 15 minutos por IP
    $rateStmt = $db->prepare(
        "SELECT COUNT(*) FROM newsletter_subscribers WHERE ip_hash = :ip_hash AND updated_at >= datetime('now', '-15 minutes')"
    );
    $rateStmt->execute([':ip_hash' => $ipHash]);
    if ((int)$rateStmt->fetchColumn() >= 10) {
        $respond(429, false, 'rate_limited', 'Muitas tentativas em sequência. Aguarde alguns minutos e tente novamente.');
    }

    $existingStmt = $db->prepare('SELECT id, status FROM newsletter_subscribers WHERE email = :email LIMIT 1');
    $existingStmt->execute([':email' => $email]);
    $existing = $existingStmt->fetch();

    if ($existing) {
        if ($existing['status'] === 'ativo') {
            $respond(200, true, 'already_subscribed', 'Este e-mail já está inscrito na newsletter do ViuRS.');
        }

        $reactivateStmt = $db->prepare(
            "UPDATE newsletter_subscribers
             SET status = 'ativo',
                 nome = COALESCE(NULLIF(:nome, ''), nome),
                 cidade_rs = COALESCE(NULLIF(:cidade_rs, ''), cidade_rs),
                 origem = :origem,
                 lgpd_consent = 1,
                 lgpd_consent_at = datetime('now'),
                 ip_hash = :ip_hash,
                 updated_at = datetime('now')
             WHERE id = :id"
        );
        $reactivateStmt->execute([
            ':nome' => $nome,
            ':cidade_rs' => $cidadeRs,
            ':origem' => $origem,
            ':ip_hash' => $ipHash,
            ':id' => (int)$existing['id'],
        ]);

        $respond(200, true, 'resubscribed', 'Sua inscrição foi reativada com sucesso!');
    }

    $token = bin2hex(random_bytes(24));
    $insertStmt = $db->prepare(
        "INSERT INTO newsletter_subscribers
            (email, nome, cidade_rs, origem, lgpd_consent, lgpd_consent_at, ip_hash, status, unsubscribe_token)
         VALUES
            (:email, NULLIF(:nome, ''), NULLIF(:cidade_rs, ''), :origem, 1, datetime('now'), :ip_hash, 'ativo', :token)"
    );
    $insertStmt->execute([
        ':email' => $email,
        ':nome' => $nome,
        ':cidade_rs' => $cidadeRs,
        ':origem' => $origem,
        ':ip_hash' => $ipHash,
        ':token' => $token,
    ]);

    $respond(201, true, 'subscribed', 'Inscrição confirmada! Você receberá os próximos destaques do ViuRS.');
} catch (Throwable $e) {
    $respond(500, false, 'server_error', 'Não foi possível registrar sua inscrição agora. Tente novamente em instantes.');
}
