<?php
/**
 * Recebe o formulário de contato do ViuRS e envia por e-mail.
 *
 * Substitui o `data-netlify="true"`, que só funciona dentro do Netlify.
 * Roda em hospedagem compartilhada com PHP (Hostinger).
 *
 * ANTES DE PUBLICAR: crie a caixa de e-mail contato@viurs.com.br no hPanel
 * (Emails > Contas de e-mail). Sem ela a mensagem não tem para onde ir.
 */

declare(strict_types=1);

const DESTINO = 'contato@viurs.com.br';
// Remetente no MESMO domínio do site: provedores de e-mail (Gmail, Outlook)
// descartam ou mandam para spam mensagens cujo "From" não bate com o servidor.
const REMETENTE = 'no-reply@viurs.com.br';
const MAX_NOME = 100;
const MAX_EMAIL = 254;
const MAX_MENSAGEM = 5000;

function redirecionar(string $caminho): never
{
    header('Location: ' . $caminho, true, 303);
    exit;
}

function falhar(int $codigo, string $texto): never
{
    http_response_code($codigo);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Erro — ViuRS</title></head><body style="font-family:system-ui,sans-serif;max-width:740px;margin:4rem auto;padding:0 1rem">'
        . '<h1>Não foi possível enviar</h1><p>' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</p>'
        . '<p><a href="/contato/">Voltar para o formulário</a></p></body></html>';
    exit;
}

// Só aceita envio do formulário (POST). Acesso direto pela barra de endereço volta ao formulário.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirecionar('/contato/');
}

// Honeypot: campo escondido que pessoas não veem e robôs preenchem.
// Finge sucesso para o robô não tentar de novo.
if (trim((string) ($_POST['bot-field'] ?? '')) !== '') {
    redirecionar('/obrigado/');
}

// Remove quebras de linha de campos que vão para o cabeçalho do e-mail.
// Sem isso alguém poderia injetar cabeçalhos extras (ex.: Bcc para spam).
function limpar_linha(string $valor): string
{
    return trim(str_replace(["\r", "\n", "%0a", "%0d"], ' ', $valor));
}

$nome = limpar_linha((string) ($_POST['nome'] ?? ''));
$email = limpar_linha((string) ($_POST['email'] ?? ''));
$mensagem = trim((string) ($_POST['mensagem'] ?? ''));

if ($nome === '' || $email === '' || $mensagem === '') {
    falhar(400, 'Preencha nome, e-mail e mensagem.');
}
if (mb_strlen($nome) > MAX_NOME || mb_strlen($email) > MAX_EMAIL || mb_strlen($mensagem) > MAX_MENSAGEM) {
    falhar(400, 'Algum campo ficou grande demais.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    falhar(400, 'O e-mail informado não parece válido.');
}

$assunto = mb_encode_mimeheader('[ViuRS] Contato de ' . $nome, 'UTF-8');
$corpo = "Nome: {$nome}\nE-mail: {$email}\n\nMensagem:\n{$mensagem}\n";

$cabecalhos = [
    'From' => 'ViuRS <' . REMETENTE . '>',
    'Reply-To' => $email, // responder no e-mail já vai para quem escreveu
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
];

if (!mail(DESTINO, $assunto, $corpo, $cabecalhos)) {
    falhar(500, 'O servidor não conseguiu enviar a mensagem. Escreva direto para ' . DESTINO . '.');
}

redirecionar('/obrigado/');
