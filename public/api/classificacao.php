<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function viurs_standings_strip_accents(string $text): string
{
    $map = [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
        'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
        'ç' => 'c', 'ñ' => 'n',
        'Á' => 'a', 'À' => 'a', 'Ã' => 'a', 'Â' => 'a', 'Ä' => 'a',
        'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
        'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
        'Ó' => 'o', 'Ò' => 'o', 'Õ' => 'o', 'Ô' => 'o', 'Ö' => 'o',
        'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u',
        'Ç' => 'c', 'Ñ' => 'n',
    ];
    return strtolower(strtr($text, $map));
}

function viurs_standings_is_gaucho_team(int $teamId, string $teamName): bool
{
    $gauchoTeamIds = [130, 119, 152, 146, 1202, 1205, 1216];
    if (in_array($teamId, $gauchoTeamIds, true)) {
        return true;
    }

    $normalizedName = trim(viurs_standings_strip_accents($teamName));
    $exactNames = [
        'gremio',
        'internacional',
        'sc internacional',
        'internacional rs',
        'internacional-rs',
        'juventude',
        'ec juventude',
        'caxias',
        'ser caxias',
        'sao jose rs',
        'sao jose-rs',
        'ec sao jose',
        'ypiranga rs',
        'ypiranga-rs',
        'ypiranga fc',
        'pelotas',
        'ec pelotas',
        'brasil de pelotas',
        'ge brasil',
        'novo hamburgo',
        'ec novo hamburgo',
        'sao luiz',
        'ec sao luiz',
        'avenida',
        'ec avenida',
        'guarany de bage',
        'monsoon',
        'aimore',
        'ce aimore',
        'esportivo',
        'santa cruz rs',
        'santa cruz-rs',
    ];

    if (in_array($normalizedName, $exactNames, true)) {
        return true;
    }

    return preg_match('/^(gremio|internacional|juventude|caxias)(\s+(fbpa|rs|u\d+|w|feminino))?$/', $normalizedName) === 1;
}

function viurs_classify_standings_zone(string $description): array
{
    $norm = viurs_standings_strip_accents($description);
    if ($norm === '') {
        return ['zone' => 'neutro', 'zoneLabel' => 'Sem zona definida'];
    }

    if (str_contains($norm, 'relegation') || str_contains($norm, 'rebaix')) {
        return ['zone' => 'rebaixamento', 'zoneLabel' => 'Rebaixamento'];
    }

    if (str_contains($norm, 'qualifiers') && str_contains($norm, 'libertadores')) {
        return ['zone' => 'pre-libertadores', 'zoneLabel' => 'Pré-Libertadores'];
    }

    if (str_contains($norm, 'libertadores')) {
        return ['zone' => 'libertadores', 'zoneLabel' => 'Libertadores'];
    }

    if (str_contains($norm, 'sudamericana') || str_contains($norm, 'sul-americana')) {
        return ['zone' => 'sul-americana', 'zoneLabel' => 'Sul-Americana'];
    }

    if (
        str_contains($norm, 'next round')
        || str_contains($norm, 'quarter')
        || str_contains($norm, 'semi')
        || str_contains($norm, 'final')
        || str_contains($norm, 'play-off')
        || str_contains($norm, 'playoff')
        || str_contains($norm, 'promotion')
        || str_contains($norm, 'classific')
    ) {
        return ['zone' => 'classificado', 'zoneLabel' => 'Próxima fase / Classificado'];
    }

    return ['zone' => 'neutro', 'zoneLabel' => $description];
}

function viurs_fetch_standings_upstream(string $url, string $apiKey): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => [
                'x-apisports-key: ' . $apiKey,
                'Accept: application/json',
            ],
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'status' => $status,
            'body' => is_string($body) ? $body : '',
            'error' => $err,
        ];
    }

    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 10,
            'header' => "x-apisports-key: {$apiKey}\r\nAccept: application/json\r\n",
            'ignore_errors' => true,
        ],
    ]);
    $body = @file_get_contents($url, false, $ctx);
    $status = 0;
    if (isset($http_response_header) && is_array($http_response_header)) {
        foreach ($http_response_header as $hdr) {
            if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $hdr, $m)) {
                $status = (int)$m[1];
                break;
            }
        }
    }

    return [
        'status' => $status,
        'body' => is_string($body) ? $body : '',
        'error' => $body === false ? 'Falha na requisição HTTP.' : '',
    ];
}

function viurs_normalize_standings_payload(array $rawJson, int $leagueId, int $season): array
{
    $leagueObj = $rawJson['response'][0]['league'] ?? null;
    if (!is_array($leagueObj)) {
        return [
            'league' => [
                'id' => $leagueId,
                'name' => $leagueId === 477 ? 'Campeonato Gaúcho' : 'Brasileirão Série A',
                'country' => 'Brazil',
                'logo' => '',
                'season' => $season,
            ],
            'tables' => [],
        ];
    }

    $leagueName = (string)($leagueObj['name'] ?? ($leagueId === 477 ? 'Campeonato Gaúcho' : 'Brasileirão Série A'));
    $rawStandings = $leagueObj['standings'] ?? [];
    $tables = [];

    if (is_array($rawStandings)) {
        if ($rawStandings !== [] && isset($rawStandings[0]['rank'])) {
            $rawStandings = [$rawStandings];
        }

        foreach ($rawStandings as $groupRows) {
            if (!is_array($groupRows) || $groupRows === []) {
                continue;
            }

            $groupName = trim((string)($groupRows[0]['group'] ?? ''));
            if ($groupName === '') {
                $groupName = $leagueName;
            }

            $rows = [];
            foreach ($groupRows as $row) {
                if (!is_array($row)) {
                    continue;
                }

                $teamData = is_array($row['team'] ?? null) ? $row['team'] : [];
                $teamId = (int)($teamData['id'] ?? 0);
                $teamName = (string)($teamData['name'] ?? 'Clube');
                $allStats = is_array($row['all'] ?? null) ? $row['all'] : [];
                $goalsStats = is_array($allStats['goals'] ?? null) ? $allStats['goals'] : [];

                $rawForm = strtoupper((string)($row['form'] ?? ''));
                $cleanForm = preg_replace('/[^WDL]/', '', $rawForm) ?? '';
                if (strlen($cleanForm) > 5) {
                    $cleanForm = substr($cleanForm, -5);
                }

                $description = trim((string)($row['description'] ?? ''));
                $zoneInfo = viurs_classify_standings_zone($description);

                $rows[] = [
                    'rank' => (int)($row['rank'] ?? 0),
                    'team' => [
                        'id' => $teamId,
                        'name' => $teamName,
                        'logo' => (string)($teamData['logo'] ?? ''),
                    ],
                    'points' => (int)($row['points'] ?? 0),
                    'played' => (int)($allStats['played'] ?? 0),
                    'win' => (int)($allStats['win'] ?? 0),
                    'draw' => (int)($allStats['draw'] ?? 0),
                    'lose' => (int)($allStats['lose'] ?? 0),
                    'goalsFor' => (int)($goalsStats['for'] ?? 0),
                    'goalsAgainst' => (int)($goalsStats['against'] ?? 0),
                    'goalsDiff' => (int)($row['goalsDiff'] ?? 0),
                    'form' => $cleanForm,
                    'description' => $description,
                    'zone' => $zoneInfo['zone'],
                    'zoneLabel' => $zoneInfo['zoneLabel'],
                    'isGaucho' => $leagueId === 477 ? true : viurs_standings_is_gaucho_team($teamId, $teamName),
                    'updatedAt' => (string)($row['update'] ?? ''),
                ];
            }

            if ($rows !== []) {
                $tables[] = [
                    'group' => $groupName,
                    'rows' => $rows,
                ];
            }
        }
    }

    return [
        'league' => [
            'id' => (int)($leagueObj['id'] ?? $leagueId),
            'name' => $leagueName,
            'country' => (string)($leagueObj['country'] ?? 'Brazil'),
            'logo' => (string)($leagueObj['logo'] ?? ''),
            'season' => (int)($leagueObj['season'] ?? $season),
        ],
        'tables' => $tables,
    ];
}

function viurs_handle_classificacao_request(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'message' => 'Método não permitido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: public, max-age=300');

    $allowedLeagues = [71, 477];
    $allowedSeasons = [2022, 2023, 2024, 2025, 2026];

    $leagueRaw = trim((string)($_GET['league'] ?? '71'));
    if (!ctype_digit($leagueRaw) || !in_array((int)$leagueRaw, $allowedLeagues, true)) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'message' => 'Parâmetro league inválido. Valores permitidos: 71 (Brasileirão Série A) ou 477 (Campeonato Gaúcho).',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $leagueId = (int)$leagueRaw;

    $seasonRaw = trim((string)($_GET['season'] ?? '2024'));
    if (!ctype_digit($seasonRaw) || !in_array((int)$seasonRaw, $allowedSeasons, true)) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'message' => 'Parâmetro season inválido. Valores permitidos: 2022, 2023, 2024, 2025 ou 2026.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $season = (int)$seasonRaw;

    $tz = new DateTimeZone('America/Sao_Paulo');
    $nowLocalIso = (new DateTimeImmutable('now', $tz))->format(DATE_ATOM);

    $secrets = viurs_get_secrets();
    $apiKey = $secrets['api_football_key'];
    $dailyBudget = $secrets['api_football_daily_budget'];

    if ($apiKey === '') {
        echo json_encode([
            'ok' => true,
            'configured' => false,
            'source' => 'unconfigured',
            'provider' => 'API-Football (api-sports.io)',
            'cached' => false,
            'ttl_seconds' => 21600,
            'updated_at' => $nowLocalIso,
            'message' => 'Integração oficial com API-Football pronta. Configure a API Key no servidor para exibir a classificação.',
            'league' => [
                'id' => $leagueId,
                'name' => $leagueId === 477 ? 'Campeonato Gaúcho' : 'Brasileirão Série A',
                'country' => 'Brazil',
                'logo' => '',
                'season' => $season,
            ],
            'tables' => [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $forceRefresh = (string)($_GET['refresh'] ?? '') === '1';
    $cacheKey = 'standings:' . $leagueId . ':' . $season;
    $ttlSeconds = $season <= 2024 ? 86400 : 21600;

    try {
        $db = viurs_get_db();
        $cacheStmt = $db->prepare('SELECT payload, fetched_at, expires_at FROM sports_cache WHERE cache_key = :key LIMIT 1');
        $cacheStmt->execute([':key' => $cacheKey]);
        $cachedRow = $cacheStmt->fetch();

        $nowUtc = time();
        if ($cachedRow) {
            $fetchedTs = strtotime((string)$cachedRow['fetched_at'] . ' UTC') ?: (strtotime((string)$cachedRow['fetched_at']) ?: 0);
            $expiresTs = strtotime((string)$cachedRow['expires_at'] . ' UTC') ?: (strtotime((string)$cachedRow['expires_at']) ?: 0);
            $allowBypass = $forceRefresh && ($nowUtc - $fetchedTs >= 300);

            if ($expiresTs > $nowUtc && !$allowBypass) {
                $decoded = json_decode((string)$cachedRow['payload'], true);
                if (is_array($decoded)) {
                    $decoded['cached'] = true;
                    echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }
        }

        $quotaDate = gmdate('Y-m-d');
        $quotaStmt = $db->prepare('SELECT requests_used FROM sports_quota WHERE quota_date = :d LIMIT 1');
        $quotaStmt->execute([':d' => $quotaDate]);
        $requestsUsed = (int)($quotaStmt->fetchColumn() ?: 0);

        if ($requestsUsed >= $dailyBudget) {
            if ($cachedRow) {
                $decoded = json_decode((string)$cachedRow['payload'], true);
                if (is_array($decoded)) {
                    $decoded['cached'] = true;
                    $decoded['stale'] = true;
                    $decoded['quota'] = ['used' => $requestsUsed, 'budget' => $dailyBudget];
                    $decoded['message'] = 'Orçamento diário de consultas atingido; exibindo última classificação salva.';
                    echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }

            echo json_encode([
                'ok' => true,
                'configured' => true,
                'source' => 'quota_reached',
                'provider' => 'API-Football (api-sports.io)',
                'cached' => false,
                'ttl_seconds' => $ttlSeconds,
                'quota' => ['used' => $requestsUsed, 'budget' => $dailyBudget],
                'updated_at' => $nowLocalIso,
                'message' => 'Orçamento diário da API atingido para proteção da cota gratuita. Atualiza novamente após 00:00 UTC.',
                'league' => [
                    'id' => $leagueId,
                    'name' => $leagueId === 477 ? 'Campeonato Gaúcho' : 'Brasileirão Série A',
                    'country' => 'Brazil',
                    'logo' => '',
                    'season' => $season,
                ],
                'tables' => [],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $apiUrl = 'https://v3.football.api-sports.io/standings?league=' . $leagueId . '&season=' . $season;
        $resp = viurs_fetch_standings_upstream($apiUrl, $apiKey);
        $rawJson = json_decode($resp['body'], true);

        $apiErrors = is_array($rawJson) && !empty($rawJson['errors'])
            ? json_encode($rawJson['errors'], JSON_UNESCAPED_UNICODE)
            : null;
        $lastError = ($resp['status'] >= 400 || $resp['status'] === 0)
            ? ($resp['error'] ?: 'HTTP ' . $resp['status'])
            : $apiErrors;

        $quotaUpsert = $db->prepare(
            "INSERT INTO sports_quota (quota_date, requests_used, last_status, last_error, updated_at)
             VALUES (:d, 1, :st, :err, datetime('now'))
             ON CONFLICT(quota_date) DO UPDATE SET
               requests_used = requests_used + 1,
               last_status = excluded.last_status,
               last_error = excluded.last_error,
               updated_at = datetime('now')"
        );
        $quotaUpsert->execute([
            ':d' => $quotaDate,
            ':st' => $resp['status'],
            ':err' => $lastError,
        ]);
        $requestsUsed++;

        if ($resp['status'] !== 200 || !is_array($rawJson) || !empty($rawJson['errors'])) {
            if (is_array($rawJson) && !empty($rawJson['errors']['plan'])) {
                echo json_encode([
                    'ok' => false,
                    'configured' => true,
                    'source' => 'plan_limited',
                    'provider' => 'API-Football (api-sports.io)',
                    'quota' => ['used' => $requestsUsed, 'budget' => $dailyBudget],
                    'updated_at' => $nowLocalIso,
                    'message' => 'A temporada solicitada não está disponível no plano gratuito da API-Football (temporadas disponíveis: 2022 a 2024).',
                    'league' => [
                        'id' => $leagueId,
                        'name' => $leagueId === 477 ? 'Campeonato Gaúcho' : 'Brasileirão Série A',
                        'country' => 'Brazil',
                        'logo' => '',
                        'season' => $season,
                    ],
                    'tables' => [],
                ], JSON_UNESCAPED_UNICODE);
                exit;
            }

            if ($cachedRow) {
                $decoded = json_decode((string)$cachedRow['payload'], true);
                if (is_array($decoded)) {
                    $decoded['cached'] = true;
                    $decoded['stale'] = true;
                    $decoded['quota'] = ['used' => $requestsUsed, 'budget' => $dailyBudget];
                    $decoded['message'] = 'Falha temporária na API oficial; exibindo última classificação em cache.';
                    echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }

            http_response_code(502);
            echo json_encode([
                'ok' => false,
                'configured' => true,
                'source' => 'upstream_error',
                'provider' => 'API-Football (api-sports.io)',
                'updated_at' => $nowLocalIso,
                'message' => 'Não foi possível consultar a tabela oficial neste momento.',
                'league' => [
                    'id' => $leagueId,
                    'name' => $leagueId === 477 ? 'Campeonato Gaúcho' : 'Brasileirão Série A',
                    'country' => 'Brazil',
                    'logo' => '',
                    'season' => $season,
                ],
                'tables' => [],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $normalized = viurs_normalize_standings_payload($rawJson, $leagueId, $season);

        $payloadObj = [
            'ok' => true,
            'configured' => true,
            'source' => 'api-football',
            'provider' => 'API-Football (api-sports.io)',
            'cached' => false,
            'ttl_seconds' => $ttlSeconds,
            'quota' => ['used' => $requestsUsed, 'budget' => $dailyBudget],
            'updated_at' => $nowLocalIso,
            'league' => $normalized['league'],
            'tables' => $normalized['tables'],
        ];

        $fetchedUtc = gmdate('Y-m-d H:i:s', $nowUtc);
        $expiresUtc = gmdate('Y-m-d H:i:s', $nowUtc + $ttlSeconds);

        $cacheUpsert = $db->prepare(
            'INSERT INTO sports_cache (cache_key, payload, has_live, fetched_at, expires_at)
             VALUES (:k, :p, 0, :fa, :ea)
             ON CONFLICT(cache_key) DO UPDATE SET
               payload = excluded.payload,
               has_live = excluded.has_live,
               fetched_at = excluded.fetched_at,
               expires_at = excluded.expires_at'
        );
        $cacheUpsert->execute([
            ':k' => $cacheKey,
            ':p' => json_encode($payloadObj, JSON_UNESCAPED_UNICODE),
            ':fa' => $fetchedUtc,
            ':ea' => $expiresUtc,
        ]);

        echo json_encode($payloadObj, JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'configured' => true,
            'source' => 'server_error',
            'updated_at' => $nowLocalIso,
            'message' => 'Erro interno ao processar a classificação.',
            'league' => [
                'id' => $leagueId,
                'name' => $leagueId === 477 ? 'Campeonato Gaúcho' : 'Brasileirão Série A',
                'country' => 'Brazil',
                'logo' => '',
                'season' => $season,
            ],
            'tables' => [],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (PHP_SAPI !== 'cli' || realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    viurs_handle_classificacao_request();
}
