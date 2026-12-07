<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function viurs_strip_accents(string $text): string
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

function viurs_is_gaucho_team_name(string $normalizedName): bool
{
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

    if (preg_match('/^(gremio|internacional|juventude|caxias)(\s+(fbpa|rs|u\d+|w|feminino))?$/', $normalizedName) === 1) {
        return true;
    }

    return false;
}

function viurs_is_gaucho_match(array $fixture): bool
{
    $leagueId = (int)($fixture['league']['id'] ?? 0);
    $leagueName = viurs_strip_accents((string)($fixture['league']['name'] ?? ''));

    if ($leagueId === 477 || str_contains($leagueName, 'gaucho')) {
        return true;
    }

    $isInternationalFifa = str_contains($leagueName, 'club world cup') || str_contains($leagueName, 'intercontinental');
    if (!viurs_is_brazil_highlight($fixture) && !$isInternationalFifa) {
        return false;
    }

    $gauchoTeamIds = [130, 119, 152, 146, 1202, 1205, 1216];
    $homeId = (int)($fixture['teams']['home']['id'] ?? 0);
    $awayId = (int)($fixture['teams']['away']['id'] ?? 0);

    if (in_array($homeId, $gauchoTeamIds, true) || in_array($awayId, $gauchoTeamIds, true)) {
        return true;
    }

    $home = viurs_strip_accents((string)($fixture['teams']['home']['name'] ?? ''));
    $away = viurs_strip_accents((string)($fixture['teams']['away']['name'] ?? ''));

    return viurs_is_gaucho_team_name($home) || viurs_is_gaucho_team_name($away);
}

function viurs_is_brazil_highlight(array $fixture): bool
{
    $country = viurs_strip_accents((string)($fixture['league']['country'] ?? ''));
    $leagueName = viurs_strip_accents((string)($fixture['league']['name'] ?? ''));

    if ($country === 'brazil') {
        return true;
    }

    $southAmericaComps = ['copa libertadores', 'copa sudamericana', 'recopa sudamericana'];
    foreach ($southAmericaComps as $comp) {
        if (str_contains($leagueName, $comp)) {
            return true;
        }
    }

    return false;
}

function viurs_normalize_api_football_fixtures(array $rawResponse, string $date): array
{
    $items = $rawResponse['response'] ?? [];
    if (!is_array($items)) {
        $items = [];
    }

    $liveShorts = ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'SUSP', 'INT', 'LIVE'];
    $scheduledShorts = ['TBD', 'NS'];
    $finishedShorts = ['FT', 'AET', 'PEN'];

    $tz = new DateTimeZone('America/Sao_Paulo');
    $gauchos = [];
    $brasil = [];
    $hasLive = false;
    $nearestUpcomingTimestamp = null;

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $isGaucho = viurs_is_gaucho_match($item);
        $isBrazil = $isGaucho || viurs_is_brazil_highlight($item);
        if (!$isBrazil) {
            continue;
        }

        $short = strtoupper((string)($item['fixture']['status']['short'] ?? 'NS'));
        $elapsed = $item['fixture']['status']['elapsed'] ?? null;

        if (in_array($short, $liveShorts, true)) {
            $status = 'ao-vivo';
            $hasLive = true;
        } elseif (in_array($short, $scheduledShorts, true)) {
            $status = 'agendado';
        } elseif (in_array($short, $finishedShorts, true)) {
            $status = 'encerrado';
        } else {
            $status = 'outro';
        }

        $isoDate = (string)($item['fixture']['date'] ?? '');
        $timeFormatted = '--:--';
        $matchTimestamp = null;
        if ($isoDate !== '') {
            try {
                $dt = new DateTimeImmutable($isoDate);
                $dtLocal = $dt->setTimezone($tz);
                $timeFormatted = $dtLocal->format('H:i');
                $matchTimestamp = $dtLocal->getTimestamp();
            } catch (Throwable $e) {
                $timeFormatted = '--:--';
            }
        }

        if ($status === 'agendado' && $matchTimestamp !== null) {
            $nowTs = time();
            if ($matchTimestamp >= $nowTs && ($nearestUpcomingTimestamp === null || $matchTimestamp < $nearestUpcomingTimestamp)) {
                $nearestUpcomingTimestamp = $matchTimestamp;
            }
        }

        $normalized = [
            'id' => (int)($item['fixture']['id'] ?? 0),
            'status' => $status,
            'statusShort' => $short,
            'elapsed' => is_numeric($elapsed) ? (int)$elapsed : null,
            'time' => $timeFormatted,
            'date' => $date,
            'championship' => (string)($item['league']['name'] ?? 'Competição'),
            'championshipLogo' => (string)($item['league']['logo'] ?? ''),
            'stadium' => (string)($item['fixture']['venue']['name'] ?? 'A confirmar'),
            'city' => (string)($item['fixture']['venue']['city'] ?? ''),
            'teamA' => [
                'name' => (string)($item['teams']['home']['name'] ?? 'Mandante'),
                'logo' => (string)($item['teams']['home']['logo'] ?? ''),
            ],
            'teamB' => [
                'name' => (string)($item['teams']['away']['name'] ?? 'Visitante'),
                'logo' => (string)($item['teams']['away']['logo'] ?? ''),
            ],
            'scoreA' => is_numeric($item['goals']['home'] ?? null) ? (int)$item['goals']['home'] : null,
            'scoreB' => is_numeric($item['goals']['away'] ?? null) ? (int)$item['goals']['away'] : null,
            'isGaucho' => $isGaucho,
            '_sortPriority' => $status === 'ao-vivo' ? 0 : ($status === 'agendado' ? 1 : ($status === 'encerrado' ? 2 : 3)),
            '_sortTs' => $matchTimestamp ?? 0,
        ];

        if ($isGaucho) {
            $gauchos[] = $normalized;
        }
        $brasil[] = $normalized;
    }

    $sorter = static function (array $a, array $b): int {
        if ($a['_sortPriority'] !== $b['_sortPriority']) {
            return $a['_sortPriority'] <=> $b['_sortPriority'];
        }
        if ($a['isGaucho'] !== $b['isGaucho']) {
            return $a['isGaucho'] ? -1 : 1;
        }
        return $a['_sortTs'] <=> $b['_sortTs'];
    };

    usort($gauchos, $sorter);
    usort($brasil, $sorter);

    $clean = static function (array $list): array {
        return array_map(static function (array $row): array {
            unset($row['_sortPriority'], $row['_sortTs']);
            return $row;
        }, $list);
    };

    return [
        'has_live' => $hasLive,
        'nearest_upcoming_ts' => $nearestUpcomingTimestamp,
        'matches' => [
            'gauchos' => $clean($gauchos),
            'brasil' => array_slice($clean($brasil), 0, 20),
        ],
    ];
}

function viurs_fetch_api_football(string $url, string $apiKey): array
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

function viurs_handle_jogos_request(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'message' => 'Método não permitido.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: public, max-age=30');

    $tz = new DateTimeZone('America/Sao_Paulo');
    $todayObj = new DateTimeImmutable('today', $tz);
    $todayStr = $todayObj->format('Y-m-d');

    $dateParam = trim((string)($_GET['date'] ?? $todayStr));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateParam)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Parâmetro date inválido. Use YYYY-MM-DD.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $requestedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dateParam, $tz);
    if (!$requestedDate || $requestedDate->format('Y-m-d') !== $dateParam) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Data inválida.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $diffDays = (int)$todayObj->diff($requestedDate)->format('%r%a');
    if ($diffDays < -7 || $diffDays > 7) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'message' => 'Consulta limitada a um intervalo de ±7 dias a partir de hoje.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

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
            'date' => $dateParam,
            'timezone' => 'America/Sao_Paulo',
            'has_live' => false,
            'cached' => false,
            'updated_at' => $nowLocalIso,
            'message' => 'Integração oficial com API-Football pronta. Configure a API Key no servidor para ativar placares em tempo real.',
            'matches' => [
                'gauchos' => [],
                'brasil' => [],
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $forceRefresh = (string)($_GET['refresh'] ?? '') === '1';
    $cacheKey = 'fixtures:' . $dateParam;

    try {
        $db = viurs_get_db();
        $cacheStmt = $db->prepare('SELECT payload, has_live, fetched_at, expires_at FROM sports_cache WHERE cache_key = :key LIMIT 1');
        $cacheStmt->execute([':key' => $cacheKey]);
        $cachedRow = $cacheStmt->fetch();

        $nowUtc = time();
        if ($cachedRow) {
            $fetchedTs = strtotime((string)$cachedRow['fetched_at']) ?: 0;
            $expiresTs = strtotime((string)$cachedRow['expires_at']) ?: 0;
            $allowBypass = $forceRefresh && ($nowUtc - $fetchedTs >= 60);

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
                    $decoded['message'] = 'Orçamento diário de consultas atingido; exibindo último registro salvo.';
                    echo json_encode($decoded, JSON_UNESCAPED_UNICODE);
                    exit;
                }
            }

            echo json_encode([
                'ok' => true,
                'configured' => true,
                'source' => 'quota_reached',
                'provider' => 'API-Football (api-sports.io)',
                'date' => $dateParam,
                'timezone' => 'America/Sao_Paulo',
                'has_live' => false,
                'cached' => false,
                'quota' => ['used' => $requestsUsed, 'budget' => $dailyBudget],
                'updated_at' => $nowLocalIso,
                'message' => 'Orçamento diário da API atingido para proteção da cota gratuita. Atualiza novamente após 00:00 UTC.',
                'matches' => ['gauchos' => [], 'brasil' => []],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $apiUrl = 'https://v3.football.api-sports.io/fixtures?date=' . rawurlencode($dateParam) . '&timezone=America%2FSao_Paulo';
        $resp = viurs_fetch_api_football($apiUrl, $apiKey);
        $rawJson = json_decode($resp['body'], true);

        $apiErrors = is_array($rawJson) && !empty($rawJson['errors']) ? json_encode($rawJson['errors'], JSON_UNESCAPED_UNICODE) : null;
        $lastError = $resp['status'] >= 400 || $resp['status'] === 0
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
            if ($cachedRow) {
                $decoded = json_decode((string)$cachedRow['payload'], true);
                if (is_array($decoded)) {
                    $decoded['cached'] = true;
                    $decoded['stale'] = true;
                    $decoded['quota'] = ['used' => $requestsUsed, 'budget' => $dailyBudget];
                    $decoded['message'] = 'Falha temporária na API oficial; exibindo último placar em cache.';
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
                'date' => $dateParam,
                'updated_at' => $nowLocalIso,
                'message' => 'Não foi possível consultar os jogos oficiais neste momento.',
                'matches' => ['gauchos' => [], 'brasil' => []],
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $normalized = viurs_normalize_api_football_fixtures($rawJson, $dateParam);
        $hasLive = $normalized['has_live'];
        $nearestUpcomingTs = $normalized['nearest_upcoming_ts'];

        if ($hasLive) {
            $ttlSeconds = 120;
        } elseif ($dateParam === $todayStr && $nearestUpcomingTs !== null && ($nearestUpcomingTs - $nowUtc) <= 7200) {
            $ttlSeconds = 300;
        } else {
            $ttlSeconds = 1800;
        }

        $payloadObj = [
            'ok' => true,
            'configured' => true,
            'source' => 'api-football',
            'provider' => 'API-Football (api-sports.io)',
            'date' => $dateParam,
            'timezone' => 'America/Sao_Paulo',
            'has_live' => $hasLive,
            'cached' => false,
            'ttl_seconds' => $ttlSeconds,
            'quota' => ['used' => $requestsUsed, 'budget' => $dailyBudget],
            'updated_at' => $nowLocalIso,
            'matches' => $normalized['matches'],
        ];

        $fetchedUtc = gmdate('Y-m-d H:i:s', $nowUtc);
        $expiresUtc = gmdate('Y-m-d H:i:s', $nowUtc + $ttlSeconds);

        $cacheUpsert = $db->prepare(
            'INSERT INTO sports_cache (cache_key, payload, has_live, fetched_at, expires_at)
             VALUES (:k, :p, :hl, :fa, :ea)
             ON CONFLICT(cache_key) DO UPDATE SET
               payload = excluded.payload,
               has_live = excluded.has_live,
               fetched_at = excluded.fetched_at,
               expires_at = excluded.expires_at'
        );
        $cacheUpsert->execute([
            ':k' => $cacheKey,
            ':p' => json_encode($payloadObj, JSON_UNESCAPED_UNICODE),
            ':hl' => $hasLive ? 1 : 0,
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
            'date' => $dateParam,
            'updated_at' => $nowLocalIso,
            'message' => 'Erro interno ao processar agenda de jogos.',
            'matches' => ['gauchos' => [], 'brasil' => []],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (PHP_SAPI !== 'cli' || realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    viurs_handle_jogos_request();
}
