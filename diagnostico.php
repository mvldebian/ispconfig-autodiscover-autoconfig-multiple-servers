<?php

require __DIR__ . '/lib/lookup.php';
require __DIR__ . '/lib/ratelimit.php';

// Aplica o bloqueio estrito: 5 acessos em 1 min, pune por 1 hora.
check_rate_limit(5, 60, 3600);

// ... resto do código original (declaração do $email, $password, etc.)

$email    = trim($_POST['email'] ?? '');
$password = (string)($_POST['password'] ?? '');
$run      = ($_SERVER['REQUEST_METHOD'] === 'POST');

$steps = [];
function step(array &$steps, string $label, string $status, string $detail = ''): void {
    $steps[] = ['label' => $label, 'status' => $status, 'detail' => $detail];
}

/**
 * Testa SMTP com STARTTLS (porta 587) e autentica com AUTH LOGIN.
 * Fluxo: TCP plain -> banner 220 -> EHLO -> STARTTLS -> 220 -> upgrade TLS
 *      -> EHLO -> AUTH LOGIN -> 334 -> user b64 -> 334 -> pass b64 -> 235.
 */
function smtp_starttls_auth_test(string $host, int $port, string $user, string $pass, int $timeout = 10): array {
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client("tcp://{$host}:{$port}", $errno, $errstr, $timeout);
    if (!$fp) return ['ok' => false, 'msg' => "TCP: {$errstr} ({$errno})"];

    stream_set_timeout($fp, $timeout);
    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 512)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') break;
        }
        return $out;
    };

    $banner = $read();
    if (strpos($banner, '220') !== 0) { fclose($fp); return ['ok' => false, 'msg' => 'Banner invalido: ' . trim($banner)]; }

    fwrite($fp, "EHLO diagnostico.eth1.com.br\r\n");
    $ehlo = $read();
    if (strpos($ehlo, '250') !== 0) { fclose($fp); return ['ok' => false, 'msg' => 'EHLO falhou: ' . trim($ehlo)]; }

    if (stripos($ehlo, 'STARTTLS') === false) {
        fclose($fp);
        return ['ok' => false, 'msg' => 'Servidor nao oferece STARTTLS no EHLO'];
    }

    fwrite($fp, "STARTTLS\r\n");
    $r = $read();
    if (strpos($r, '220') !== 0) { fclose($fp); return ['ok' => false, 'msg' => 'STARTTLS recusado: ' . trim($r)]; }

    $crypto = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
    if ($crypto !== true) {
        fclose($fp);
        return ['ok' => false, 'msg' => 'Handshake TLS falhou'];
    }

    fwrite($fp, "EHLO diagnostico.eth1.com.br\r\n");
    $ehlo2 = $read();
    if (strpos($ehlo2, '250') !== 0) { fclose($fp); return ['ok' => false, 'msg' => 'EHLO pos-TLS falhou: ' . trim($ehlo2)]; }

    fwrite($fp, "AUTH LOGIN\r\n");
    $r = $read();
    if (strpos($r, '334') !== 0) { fclose($fp); return ['ok' => false, 'msg' => 'Servidor nao aceita AUTH LOGIN: ' . trim($r)]; }

    fwrite($fp, base64_encode($user) . "\r\n");
    $r = $read();
    if (strpos($r, '334') !== 0) { fclose($fp); return ['ok' => false, 'msg' => 'Usuario rejeitado: ' . trim($r)]; }

    fwrite($fp, base64_encode($pass) . "\r\n");
    $r = $read();

    fwrite($fp, "QUIT\r\n");
    fclose($fp);

    if (strpos($r, '235') === 0) return ['ok' => true, 'msg' => 'Autenticacao aceita (235) apos STARTTLS'];
    return ['ok' => false, 'msg' => 'Autenticacao recusada: ' . trim($r)];
}

if ($run) {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        step($steps, 'Formato do e-mail', 'fail', 'E-mail invalido.');
        $run = false;
    } elseif ($password === '') {
        step($steps, 'Senha', 'fail', 'Senha nao informada.');
        $run = false;
    }
}

$mail_host = null;
$idx = null;

if ($run) {
    $domain = substr(strrchr($email, '@'), 1);
    $panels = get_panels();

    $t0 = microtime(true);
    $sessions = login_all_panels($panels);
    $elapsed_login = (int) round((microtime(true) - $t0) * 1000);

    if (empty($sessions)) {
        step($steps, 'Login nos paineis', 'fail',
             'Nenhum dos ' . count($panels) . ' paineis autenticou (' . $elapsed_login . ' ms).');
        $run = false;
    } else {
        $nomes = [];
        foreach ($sessions as $i => $sid) { $nomes[] = $panels[$i]['name']; }
        step($steps, 'Login nos paineis', 'ok',
             count($sessions) . '/' . count($panels) . ' autenticaram em ' . $elapsed_login . ' ms: <strong>' . implode(', ', $nomes) . '</strong>');
    }
}

if ($run) {
    $t0 = microtime(true);
    $idx = find_panel_index_for_domain($domain, $panels, $sessions);
    $elapsed_search = (int) round((microtime(true) - $t0) * 1000);

    if ($idx === null) {
        step($steps, 'Busca do dominio nos paineis', 'fail',
             "Dominio <code>{$domain}</code> nao encontrado nos paineis autenticados ({$elapsed_search} ms).");
        $run = false;
    } else {
        step($steps, 'Busca do dominio nos paineis', 'ok',
             "Encontrado em <strong>{$panels[$idx]['name']}</strong> em {$elapsed_search} ms.");
    }
}

if ($run && $idx !== null) {
    $t0 = microtime(true);
    $mail_host = get_mail_host_from_panel($panels[$idx], $sessions[$idx], $domain);
    $elapsed_host = (int) round((microtime(true) - $t0) * 1000);

    step($steps, 'Hostname do servidor de e-mail', 'ok',
         "<code>{$mail_host}</code> ({$elapsed_host} ms)");
}

if ($run && !empty($mail_host)) {
    // --- IMAP 993/SSL ---
    $imap_port = 993;
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client("ssl://{$mail_host}:{$imap_port}", $errno, $errstr, 6);
    if (!$fp) {
        step($steps, "TCP IMAP {$mail_host}:{$imap_port}", 'fail',
             "Nao foi possivel conectar: {$errstr} ({$errno})");
    } else {
        $banner = trim(fgets($fp, 512) ?: '');
        fclose($fp);
        step($steps, "TCP IMAP {$mail_host}:{$imap_port}", 'ok',
             'Porta acessivel. Banner: <code>' . htmlspecialchars($banner) . '</code>');

        if (function_exists('imap_open')) {
            $mailbox = "{" . $mail_host . ":993/imap/ssl}INBOX";
            $imap = @imap_open($mailbox, $email, $password, 0, 1);
            if ($imap) {
                step($steps, 'Login IMAP', 'ok', 'Credenciais de e-mail validas.');
                imap_close($imap);
            } else {
                $err = imap_last_error() ?: 'Falha de autenticacao';
                step($steps, 'Login IMAP', 'fail', htmlspecialchars($err));
            }
        } else {
            step($steps, 'Login IMAP', 'skip', 'Extensao PHP <code>imap</code> nao instalada.');
        }
    }

    // --- SMTP 587/STARTTLS ---
    $smtp_port = 587;
    $errno = 0; $errstr = '';
    $fp = @stream_socket_client("tcp://{$mail_host}:{$smtp_port}", $errno, $errstr, 6);
    if (!$fp) {
        step($steps, "TCP SMTP {$mail_host}:{$smtp_port}", 'fail',
             "Nao foi possivel conectar: {$errstr} ({$errno})");
    } else {
        $banner = trim(fgets($fp, 512) ?: '');
        fclose($fp);
        step($steps, "TCP SMTP {$mail_host}:{$smtp_port}", 'ok',
             'Porta acessivel. Banner: <code>' . htmlspecialchars($banner) . '</code>');

        $auth = smtp_starttls_auth_test($mail_host, $smtp_port, $email, $password);
        step($steps, 'STARTTLS + Login SMTP', $auth['ok'] ? 'ok' : 'fail', htmlspecialchars($auth['msg']));
    }
}

function status_icon(string $s): string {
    $map = ['ok' => '&#9989;', 'fail' => '&#10060;', 'skip' => '&#9193;'];
    return $map[$s] ?? '-';
}
function status_class(string $s): string {
    $map = ['ok' => 'ok', 'fail' => 'fail', 'skip' => 'skip'];
    return $map[$s] ?? '';
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Diagnóstico - Autodiscover ETH1</title>
  <style>
    :root {
      --bg: #0f172a; --bg-card: #1e293b; --bg-code: #0b1220; --border: #334155;
      --text: #e2e8f0; --muted: #94a3b8; --accent: #38bdf8; --accent-2: #22d3ee;
      --green: #4ade80; --amber: #fbbf24; --red: #f87171; --radius: 14px;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
      background: var(--bg); color: var(--text); line-height: 1.6;
      min-height: 100vh; display: flex; flex-direction: column; }
    main { flex: 1; max-width: 860px; width: 100%; margin: 0 auto; padding: 2rem 1.5rem 2rem; }
    h1 { font-size: 1.4rem; font-weight: 700; margin-bottom: 0.5rem; display: flex; align-items: center; gap: 0.5rem; }
    h1 .icon { width: 34px; height: 34px; display: grid; place-items: center;
      background: rgba(56,189,248,.12); border-radius: 8px; font-size: 1.1rem; }
    .subtitle { color: var(--muted); font-size: 0.92rem; margin-bottom: 1.75rem; }
    .card { background: var(--bg-card); border: 1px solid var(--border);
      border-radius: var(--radius); padding: 1.5rem; margin-bottom: 1.25rem; }
    form label { display: block; font-size: 0.82rem; color: var(--muted);
      text-transform: uppercase; letter-spacing: 0.05em; font-weight: 600; margin-bottom: 0.35rem; }
    form input[type=email], form input[type=password] {
      width: 100%; padding: 0.75rem 1rem; margin-bottom: 1rem;
      background: var(--bg-code); border: 1px solid var(--border); color: var(--text);
      border-radius: 8px; font-size: 0.95rem; font-family: inherit; transition: border-color 0.15s; }
    form input:focus { outline: none; border-color: var(--accent); }
    form button { background: rgba(56,189,248,.15); border: 1px solid rgba(56,189,248,.4);
      color: var(--accent); padding: 0.75rem 1.5rem; border-radius: 8px;
      font-size: 0.95rem; font-weight: 600; cursor: pointer; font-family: inherit;
      transition: background 0.15s, transform 0.1s; }
    form button:hover { background: rgba(56,189,248,.25); }
    form button:active { transform: scale(0.97); }
    .hint { color: var(--muted); font-size: 0.82rem; margin-top: 0.75rem; }
    .step { display: flex; gap: 0.85rem; padding: 0.85rem 0;
      border-bottom: 1px dashed rgba(51,65,85,.7); align-items: flex-start; }
    .step:last-child { border-bottom: none; }
    .step .ico { font-size: 1.1rem; line-height: 1.4; flex-shrink: 0; }
    .step .body { flex: 1; min-width: 0; }
    .step .label { font-size: 0.9rem; font-weight: 600; margin-bottom: 0.15rem; }
    .step .detail { color: var(--muted); font-size: 0.85rem; word-break: break-word; }
    .step .detail code, .step .detail strong { color: var(--accent-2); background: var(--bg-code);
      padding: 0.05rem 0.35rem; border-radius: 4px; font-family: "SF Mono", Consolas, monospace; font-size: 0.85em; }
    .step .detail strong { color: var(--accent); }
    .step.ok .label { color: var(--green); }
    .step.fail .label { color: var(--red); }
    .step.skip .label { color: var(--amber); }
    .verdict { padding: 1rem 1.25rem; border-radius: 10px; font-size: 0.92rem;
      border-left: 4px solid var(--border); margin-bottom: 1.25rem; }
    .verdict.ok { background: rgba(74,222,128,.08); border-left-color: var(--green); color: #c7f5d9; }
    .verdict.fail { background: rgba(248,113,113,.08); border-left-color: var(--red); color: #fecaca; }
    footer { border-top: 1px solid var(--border); padding: 1rem 1.5rem;
      color: var(--muted); font-size: 0.82rem; text-align: center; }
    footer code { color: var(--accent-2); background: var(--bg-code);
      padding: 0.1rem 0.35rem; border-radius: 4px; font-family: "SF Mono", Consolas, monospace; font-size: 0.85em; }
  </style>
</head>
<body>
<main>
  <h1><span class="icon">&#128300;</span> Diagnóstico de Conta</h1>
  <p class="subtitle">Valida a configuração automática de uma conta de e-mail do inicio ao fim.<br>Login nos paineis, descoberta do dominio, hostname do servidor, IMAP 993/SSL e SMTP 587/STARTTLS.</p>

  <div class="card">
    <form method="POST" autocomplete="off">
      <label for="email">E-mail Completo</label>
      <input type="email" id="email" name="email" required placeholder="usuario@cliente.com.br" value="<?php echo htmlspecialchars($email); ?>">
      <label for="password">Senha da Conta</label>
      <input type="password" id="password" name="password" required placeholder="Senha do e-mail">
      <button type="submit">Diagnosticar</button>
      <p class="hint">A senha é usada apenas para testar o login IMAP/SMTP e não é armazenada em disco nem em log.</p>
    </form>
  </div>

  <?php if ($run && !empty($steps)): ?>
    <?php
      $fail = count(array_filter($steps, function ($s) { return $s['status'] === 'fail'; }));
      $ok   = count(array_filter($steps, function ($s) { return $s['status'] === 'ok'; }));
    ?>
    <div class="verdict <?php echo $fail === 0 ? 'ok' : 'fail'; ?>">
      <?php if ($fail === 0): ?>
        &#9989; <strong>Conta OK</strong> - <?php echo $ok; ?> etapa(s) validada(s). Todos os clientes (Outlook, Thunderbird, celular) conseguirao se configurar automaticamente.
      <?php else: ?>
        &#10060; <strong><?php echo $fail; ?> etapa(s) com falha</strong> - a conta nao esta 100% funcional. Veja os detalhes abaixo.
      <?php endif; ?>
    </div>

    <div class="card">
      <?php foreach ($steps as $s): ?>
        <div class="step <?php echo status_class($s['status']); ?>">
          <span class="ico"><?php echo status_icon($s['status']); ?></span>
          <div class="body">
            <div class="label"><?php echo $s['label']; ?></div>
            <?php if ($s['detail'] !== ''): ?>
              <div class="detail"><?php echo $s['detail']; ?></div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>
<footer>Autodiscover ETH1 &middot; Diagnostico &middot; Endpoint: <code>diagnostico.php</code></footer>
</body>
</html>
