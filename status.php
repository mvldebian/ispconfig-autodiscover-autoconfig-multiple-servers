<?php

require __DIR__ . '/lib/lookup.php';
require __DIR__ . '/lib/ratelimit.php';

// Limite mais alto para permitir o auto-refresh da página
check_rate_limit(60, 60, 3600);

// ... resto do código original

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$panels = get_panels();
$total_time_start = microtime(true);

// ---------- 1. Login em paralelo ----------
$t0 = microtime(true);
$sessions = login_all_panels($panels);
$login_ms = (int) round((microtime(true) - $t0) * 1000);

// ---------- 2. Verifica quais painéis não autenticaram ----------
$results_by_index = [];
foreach ($panels as $i => $p) {
    if (!isset($sessions[$i])) {
        // Login falhou — marcamos como auth/offline
        $results_by_index[$i] = [
            'name'       => $p['name'],
            'url'        => $p['url'],
            'state'      => 'auth',
            'http_code'  => 0,
            'latency_ms' => 0,
            'connect_ms' => 0,
            'message'    => 'Login falhou — verifique usuário/senha do Remote API',
        ];
    }
}

// ---------- 3. get_function_list em paralelo nos painéis autenticados ----------
if (!empty($sessions)) {
    $reqs = [];
    foreach ($sessions as $i => $sid) {
        $reqs[$i] = [
            'url'     => $panels[$i]['url'] . '?get_function_list',
            'user'    => $panels[$i]['user'],
            'pass'    => $panels[$i]['pass'],
            'payload' => ['session_id' => $sid],
        ];
    }

    $t0 = microtime(true);
    $multi_results = curl_multi_post($reqs, 5);
    $list_ms = (int) round((microtime(true) - $t0) * 1000);

    foreach ($multi_results as $i => $r) {
        $p = $panels[$i];
        $state   = 'offline';
        $message = '';

        if ($r['errno'] !== 0) {
            $message = $r['errmsg'] ?: ('Erro cURL ' . $r['errno']);
        } elseif ($r['http'] === 401 || $r['http'] === 403) {
            $state   = 'auth';
            $message = 'HTTP ' . $r['http'] . ' — autenticação/permissão';
        } elseif ($r['http'] >= 200 && $r['http'] < 300) {
            $resp = $r['json']['response'] ?? null;
            if (isset($r['json']['code']) && $r['json']['code'] === 'remote_fault') {
                $state   = 'auth';
                $message = 'remote_fault: ' . ($r['json']['message'] ?? '');
            } elseif (isset($r['json']['code']) && $r['json']['code'] === 'invalid_method') {
                $state   = 'offline';
                $message = 'invalid_method — URL da chamada incorreta';
            } elseif (is_array($resp)) {
                $state   = 'online';
                $message = 'OK — ' . count($resp) . ' funções disponíveis';
            } else {
                $state   = 'online';
                $message = 'OK';
            }
        } elseif ($r['http'] === 0) {
            $message = 'Sem resposta (timeout ou SSL inválido)';
        } else {
            $message = 'HTTP ' . $r['http'];
        }

        $results_by_index[$i] = [
            'name'       => $p['name'],
            'url'        => $p['url'],
            'state'      => $state,
            'http_code'  => (int)$r['http'],
            'latency_ms' => $list_ms,
            'connect_ms' => 0,
            'message'    => $message,
        ];
    }
}

// ---------- 4. Ordena para refletir a ordem original de get_panels() ----------
ksort($results_by_index);
$results = array_values($results_by_index);

$elapsed = (int) round((microtime(true) - $total_time_start) * 1000);
$online  = count(array_filter($results, function ($r) { return $r['state'] === 'online'; }));

echo json_encode([
    'timestamp'  => date('c'),
    'elapsed_ms' => $elapsed,
    'login_ms'   => $login_ms,
    'online'     => $online,
    'total'      => count($results),
    'panels'     => $results,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
