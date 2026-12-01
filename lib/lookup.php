<?php
/**
 * Cada painel é, ao mesmo tempo, o servidor de e-mail dos domínios
 * que ele hospeda. Portanto:
 *   - fallback_mail_host = hostname do próprio painel
 *   - a resposta do server_get, se diferente, é usada só quando contém
 *     um hostname válido e NÃO é igual a string vazia.
 */
function get_panels(): array {
    return [
        [
            'name'  => 'painelvip2',
            'url'   => 'https://painelvip2.eth1.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL',
            'fallback_mail_host' => 'painelvip2.eth1.com.br',
        ],
        [
            'name'  => 'painelvip3',
            'url'   => 'https://painelvip3.eth1.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL',
            'fallback_mail_host' => 'painelvip3.eth1.com.br',
        ],
        [
            'name'  => 'painelvip4',
            'url'   => 'https://painelvip4.eth1.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL',
            'fallback_mail_host' => 'painelvip4.eth1.com.br',
        ],
        [
            'name'  => 'painelvip5',
            'url'   => 'https://painelvip5.eth1.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL',
            'fallback_mail_host' => 'painelvip5.eth1.com.br',
        ],
        [
            'name'  => 'painelvip6',
            'url'   => 'https://painelvip6.eth1.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL',
            'fallback_mail_host' => 'painelvip6.eth1.com.br',
        ],
        [
            'name'  => 'vps.spamcop',
            'url'   => 'https://vps.spamcop.com.br:8080/remote/json.php',
            'user'  => 'autodiscover_ro',
            'pass'  => 'SENHA_PAINEL',
            'fallback_mail_host' => 'vps.spamcop.com.br',
        ],
    ];
}

function curl_multi_post(array $requests, int $timeout = 5): array {
    $mh = curl_multi_init();
    $handles = [];

    foreach ($requests as $i => $r) {
        $ch = curl_init($r['url']);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($r['payload']),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Expect:',
            ],
            CURLOPT_USERPWD        => $r['user'] . ':' . $r['pass'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$i] = $ch;
    }

    $running = null;
    do {
        curl_multi_exec($mh, $running);
        curl_multi_select($mh, 0.1);
    } while ($running > 0);

    $out = [];
    foreach ($handles as $i => $ch) {
        $body  = curl_multi_getcontent($ch);
        $errno = curl_errno($ch);
        $errmsg= curl_error($ch);
        $http  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $out[$i] = [
            'errno'  => $errno,
            'errmsg' => $errmsg,
            'http'   => $http,
            'body'   => (string)$body,
            'json'   => json_decode((string)$body, true),
        ];
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);

    return $out;
}

function login_all_panels(array $panels, int $timeout = 5): array {
    $reqs = [];
    foreach ($panels as $i => $p) {
        $reqs[$i] = [
            'url'     => $p['url'] . '?login',
            'user'    => $p['user'],
            'pass'    => $p['pass'],
            'payload' => [
                'username' => $p['user'],
                'password' => $p['pass'],
            ],
        ];
    }

    $results = curl_multi_post($reqs, $timeout);
    $sessions = [];

    foreach ($results as $i => $r) {
        if ($r['errno'] !== 0) {
            error_log(sprintf('[autodiscover] %s login erro cURL %d: %s',
                $panels[$i]['name'], $r['errno'], $r['errmsg']));
            continue;
        }
        if ($r['http'] !== 200) {
            error_log(sprintf('[autodiscover] %s login HTTP %d',
                $panels[$i]['name'], $r['http']));
            continue;
        }
        $sid = $r['json']['response'] ?? null;
        if (is_string($sid) && $sid !== '') {
            $sessions[$i] = $sid;
        } else {
            error_log(sprintf('[autodiscover] %s login sem session_id: %s',
                $panels[$i]['name'], substr($r['body'], 0, 200)));
        }
    }

    return $sessions;
}

function find_panel_index_for_domain(string $domain, array $panels, array $sessions, int $timeout = 5): ?int {
    if (empty($sessions)) {
        return null;
    }

    $reqs = [];
    foreach ($sessions as $i => $sid) {
        $reqs[$i] = [
            'url'     => $panels[$i]['url'] . '?mail_domain_get_by_domain',
            'user'    => $panels[$i]['user'],
            'pass'    => $panels[$i]['pass'],
            'payload' => [
                'session_id' => $sid,
                'domain'     => $domain,
            ],
        ];
    }

    $results = curl_multi_post($reqs, $timeout);
    $found = null;

    foreach ($results as $i => $r) {
        if ($r['errno'] !== 0 || $r['http'] !== 200) {
            error_log(sprintf('[autodiscover] %s mail_domain_get_by_domain falhou (HTTP %d)',
                $panels[$i]['name'], $r['http']));
            continue;
        }
        $resp = $r['json']['response'] ?? null;
        if (!empty($resp) && is_array($resp)) {
            $found = $i;
        }
    }

    return $found;
}

/**
 * Retorna o hostname que os clientes de e-mail devem usar para IMAP/SMTP.
 *
 * Estratégia em ordem:
 *   1. Tenta server_get e usa o hostname SOMENTE se for diferente do host do painel
 *      (isso cobre setups onde o painel e o servidor de e-mail são hosts distintos).
 *   2. Se server_get não retornar nada útil, usa o próprio hostname do painel
 *      (fallback_mail_host), que é a configuração do ambiente ETH1.
 *
 * O hostname do painel é sempre o fallback final — nunca fica vazio.
 */
function get_mail_host_from_panel(array $panel, string $session_id, string $domain, int $timeout = 3): string {
    // ---- Passo 1: obter server_id ----
    $r1 = curl_multi_post([[
        'url'     => $panel['url'] . '?mail_domain_get_by_domain',
        'user'    => $panel['user'],
        'pass'    => $panel['pass'],
        'payload' => ['session_id' => $session_id, 'domain' => $domain],
    ]], $timeout);

    $r1 = $r1[0];
    if ($r1['errno'] !== 0 || $r1['http'] !== 200) {
        error_log(sprintf('[autodiscover] %s mail_domain_get_by_domain falhou - usando painel como host: %s',
            $panel['name'], $panel['fallback_mail_host']));
        return $panel['fallback_mail_host'];
    }

    // Parser tolerante para extrair server_id
    $server_id = 0;
    $resp1 = $r1['json']['response'] ?? null;
    if (is_array($resp1)) {
        if (isset($resp1[0]['server_id'])) {
            $server_id = (int)$resp1[0]['server_id'];
        } elseif (isset($resp1['server_id'])) {
            $server_id = (int)$resp1['server_id'];
        }
    }

    if ($server_id <= 0) {
        error_log(sprintf('[autodiscover] %s server_id ausente - usando painel como host: %s',
            $panel['name'], $panel['fallback_mail_host']));
        return $panel['fallback_mail_host'];
    }

    // ---- Passo 2: obter hostname ----
    $r2 = curl_multi_post([[
        'url'     => $panel['url'] . '?server_get',
        'user'    => $panel['user'],
        'pass'    => $panel['pass'],
        'payload' => ['session_id' => $session_id, 'server_id' => $server_id],
    ]], $timeout);

    $r2 = $r2[0];
    if ($r2['errno'] !== 0 || $r2['http'] !== 200) {
        error_log(sprintf('[autodiscover] %s server_get falhou (cURL %d/HTTP %d) - usando painel como host: %s',
            $panel['name'], $r2['errno'], $r2['http'], $panel['fallback_mail_host']));
        return $panel['fallback_mail_host'];
    }

    // Parser tolerante: server_get pode retornar em vários formatos
    $hostname = '';
    $resp2 = $r2['json']['response'] ?? null;
    if (is_array($resp2)) {
        if (isset($resp2['hostname']) && is_string($resp2['hostname']) && $resp2['hostname'] !== '') {
            $hostname = $resp2['hostname'];
        } elseif (isset($resp2[0]['hostname']) && is_string($resp2[0]['hostname']) && $resp2[0]['hostname'] !== '') {
            $hostname = $resp2[0]['hostname'];
        } elseif (isset($resp2['server']['hostname']) && is_string($resp2['server']['hostname']) && $resp2['server']['hostname'] !== '') {
            $hostname = $resp2['server']['hostname'];
        }
    } elseif (is_string($resp2) && $resp2 !== '') {
        $hostname = $resp2;
    }

    // Normaliza: remove porta, espaços e barras eventuais
    $hostname = trim((string)$hostname);
    if ($hostname !== '' && strpos($hostname, ':') !== false) {
        $hostname = explode(':', $hostname, 2)[0];
    }

    // Se server_get retornou um hostname VÁLIDO e diferente do próprio painel, prefere-o.
    // Caso contrário, o painel é o host — que é o cenário da ETH1.
    if ($hostname !== '' && strcasecmp($hostname, $panel['fallback_mail_host']) !== 0) {
        return $hostname;
    }

    if ($hostname === '') {
        error_log(sprintf('[autodiscover] %s hostname vazio em server_get - usando painel: %s',
            $panel['name'], $panel['fallback_mail_host']));
    }

    return $panel['fallback_mail_host'];
}

function resolve_mail_host(string $domain): ?string {
    $cache_dir = '/var/www/autoconfig.eth1.com.br/web/cache/autodiscover';
    $cache_ttl = 3600;

    $cache_file = $cache_dir . '/' . md5(strtolower($domain)) . '.json';
    if (is_file($cache_file) && (time() - filemtime($cache_file)) < $cache_ttl) {
        $cached = json_decode((string)file_get_contents($cache_file), true);
        if (!empty($cached['mail_host'])) {
            return $cached['mail_host'];
        }
    }

    $panels = get_panels();
    $sessions = login_all_panels($panels);
    if (empty($sessions)) {
        error_log('[autodiscover] nenhum painel autenticou no login');
        return null;
    }

    $idx = find_panel_index_for_domain($domain, $panels, $sessions);
    if ($idx === null) {
        return null;
    }

    $mail_host = get_mail_host_from_panel($panels[$idx], $sessions[$idx], $domain);

    if (is_dir($cache_dir) && is_writable($cache_dir)) {
        @file_put_contents($cache_file, json_encode([
            'domain'    => $domain,
            'mail_host' => $mail_host,
            'panel'     => $panels[$idx]['name'],
            'ts'        => time(),
        ]));
    }

    return $mail_host;
}
