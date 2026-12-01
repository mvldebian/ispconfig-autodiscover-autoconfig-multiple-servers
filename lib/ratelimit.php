<?php
/**
 * Aplica rate limit baseado no IP do visitante.
 * 
 * @param int $max_requests Máximo de acessos permitidos na janela.
 * @param int $window_seconds Janela de tempo em segundos (ex: 60 = 1 minuto).
 * @param int $block_seconds Tempo de bloqueio em segundos (ex: 3600 = 1 hora).
 */
function check_rate_limit(int $max_requests = 5, int $window_seconds = 60, int $block_seconds = 3600): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    // Pasta de cache para os arquivos de bloqueio
    $dir = '/var/www/autoconfig.eth1.com.br/web/cache/ratelimit/';
    
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }

    // Sanitiza o IP para usar como nome de arquivo
    $safe_ip = preg_replace('/[^a-zA-Z0-9\.\-\_]/', '_', $ip);
    $block_file = $dir . $safe_ip . '.block';
    $access_file = $dir . $safe_ip . '.access';

    // 1. Verificar se o IP já está bloqueado
    if (is_file($block_file)) {
        $block_until = (int)file_get_contents($block_file);
        if (time() < $block_until) {
            $remaining = $block_until - time();
            http_response_code(429); // Too Many Requests
            header('Retry-After: ' . $remaining);
            echo "<h1>429 Too Many Requests</h1>";
            echo "<p>Acesso bloqueado por excesso de requisições.</p>";
            echo "<p>Tente novamente em " . ceil($remaining / 60) . " minutos.</p>";
            exit;
        } else {
            @unlink($block_file); // O tempo de bloqueio expirou
        }
    }

    // 2. Registrar o acesso atual
    $now = time();
    $accesses = [];
    
    if (is_file($access_file)) {
        $content = @file_get_contents($access_file);
        if ($content) {
            $accesses = json_decode($content, true) ?: [];
        }
    }

    // Limpa acessos que já passaram da janela de 1 minuto
    $accesses = array_filter($accesses, function($timestamp) use ($now, $window_seconds) {
        return ($now - $timestamp) < $window_seconds;
    });

    // Adiciona o acesso atual
    $accesses[] = $now;
    @file_put_contents($access_file, json_encode(array_values($accesses)), LOCK_EX);

    // 3. Verifica se excedeu o limite
    if (count($accesses) > $max_requests) {
        // Cria o bloqueio de 1 hora
        @file_put_contents($block_file, $now + $block_seconds, LOCK_EX);
        
        http_response_code(429);
        header('Retry-After: ' . $block_seconds);
        echo "<h1>429 Too Many Requests</h1>";
        echo "<p>Você excedeu o limite de {$max_requests} acessos por minuto.</p>";
        echo "<p>Acesso bloqueado por 1 hora.</p>";
        exit;
    }
}
