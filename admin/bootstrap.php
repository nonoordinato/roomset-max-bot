<?php
declare(strict_types=1);

/**
 * @return array{base: string, config: array<string, mixed>, campaign_path: string}
 */
function adminBootstrap(): array
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $base = dirname(__DIR__);
    $configPath = $base . '/config.php';
    if (!is_readable($configPath)) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'config.php not found';
        exit;
    }

    /** @var array<string, mixed> $config */
    $config = require $configPath;
    $secret = (string) ($config['admin_secret'] ?? '');

    $key = (string) ($_GET['key'] ?? $_POST['key'] ?? '');
    if ($secret !== '' && $key !== '' && hash_equals($secret, $key)) {
        $_SESSION['max_bot_admin'] = true;
    }
    if (!empty($_POST['password']) && $secret !== '' && hash_equals($secret, (string) $_POST['password'])) {
        $_SESSION['max_bot_admin'] = true;
    }

    return [
        'base' => $base,
        'config' => $config,
        'campaign_path' => $base . '/data/drip_campaign.json',
    ];
}

function adminIsAuthed(): bool
{
    return !empty($_SESSION['max_bot_admin']);
}

function adminRequireAuth(): void
{
    if (!adminIsAuthed()) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'forbidden';
        exit;
    }
}

/**
 * @return list<array<string, mixed>>
 */
function adminLoadSteps(string $path): array
{
    if (!is_readable($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return [];
    }
    try {
        /** @var array<string, mixed> $data */
        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        return [];
    }
    $steps = $data['steps'] ?? [];
    return is_array($steps) ? $steps : [];
}

/**
 * @param list<array<string, mixed>> $steps
 */
function adminSaveSteps(string $path, array $steps): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Не удалось создать data/');
    }
    $json = json_encode(['steps' => $steps], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if ($json === false) {
        throw new RuntimeException('json_encode failed');
    }
    if (@file_put_contents($path, $json, LOCK_EX) === false) {
        throw new RuntimeException('Не удалось записать drip_campaign.json');
    }
}

function adminH(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function adminNavTab(string $current, string $tab, string $label): string
{
    $active = $current === $tab ? ' nav-active' : '';
    $q = $tab === 'drip' ? '?' : ('?tab=' . rawurlencode($tab));
    return '<a class="nav-link' . $active . '" href="' . adminH($q) . '">' . adminH($label) . '</a>';
}

/**
 * @return list<array<string, mixed>>
 */
function adminLoadAllUsers(string $base): array
{
    $dir = $base . '/data/users';
    if (!is_dir($dir)) {
        return [];
    }
    $out = [];
    foreach (glob($dir . '/*.json') ?: [] as $path) {
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            continue;
        }
        try {
            /** @var array<string, mixed> $data */
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            continue;
        }
        $uid = (int) ($data['user_id'] ?? 0);
        if ($uid === 0 && preg_match('/(\d+)\.json$/', $path, $m)) {
            $uid = (int) $m[1];
            $data['user_id'] = $uid;
        }
        $data['_source'] = adminUserStartSource($base, $uid);
        $out[] = $data;
    }
    usort($out, static function (array $a, array $b): int {
        $ca = (int) ($a['contact_at'] ?? 0);
        $cb = (int) ($b['contact_at'] ?? 0);
        if ($ca !== $cb) {
            return $cb <=> $ca;
        }
        return ((int) ($b['started_at'] ?? 0)) <=> ((int) ($a['started_at'] ?? 0));
    });
    return $out;
}

function adminUserStartSource(string $base, int $userId): string
{
    $path = $base . '/data/user_start_source/' . $userId . '.txt';
    if (!is_readable($path)) {
        return '';
    }
    return trim((string) @file_get_contents($path));
}

/**
 * @param list<array<string, mixed>> $users
 * @return array{total: int, with_contact: int, started_only: int, drip_steps_sent: int}
 */
function adminUserStats(array $users): array
{
    $withContact = 0;
    $dripSent = 0;
    foreach ($users as $u) {
        if (!empty($u['contact_at'])) {
            $withContact++;
        }
        $ds = $u['drip_sent'] ?? [];
        if (is_array($ds)) {
            $dripSent += count($ds);
        }
    }
    $total = count($users);
    return [
        'total' => $total,
        'with_contact' => $withContact,
        'started_only' => $total - $withContact,
        'drip_steps_sent' => $dripSent,
    ];
}

function adminFormatTime($ts): string
{
    if ($ts === null || $ts === '' || (int) $ts === 0) {
        return '—';
    }
    return date('d.m.Y H:i', (int) $ts);
}

/**
 * @param array<string, mixed> $config
 */
function adminLogFilePath(array $config, string $base): string
{
    $p = trim((string) ($config['logfile'] ?? ''));
    return $p !== '' ? $p : $base . '/data/logs/bot.log';
}

function adminTailLog(string $path, int $maxLines): string
{
    if ($maxLines < 1) {
        $maxLines = 100;
    }
    if ($maxLines > 2000) {
        $maxLines = 2000;
    }
    if (!is_readable($path)) {
        return '';
    }
    $chunk = @file_get_contents($path, false, null, -min(512000, max(1, (int) filesize($path))));
    if ($chunk === false) {
        return '';
    }
    $lines = preg_split('/\r\n|\r|\n/', $chunk) ?: [];
    if (count($lines) > $maxLines) {
        $lines = array_slice($lines, -$maxLines);
    }
    return implode("\n", $lines);
}

function adminReadDataFile(string $base, string $relative): string
{
    $relative = str_replace('\\', '/', $relative);
    if ($relative === '' || strpos($relative, '..') !== false) {
        return '';
    }
    $path = $base . '/data/' . ltrim($relative, '/');
    if (!is_readable($path) || !is_file($path)) {
        return '';
    }
    $realBase = realpath($base . '/data');
    $realPath = realpath($path);
    if ($realBase === false || $realPath === false || strpos($realPath, $realBase) !== 0) {
        return '';
    }
    return (string) @file_get_contents($path);
}

/**
 * @return list<string>
 */
function adminListUserStartSourceFiles(string $base): array
{
    $dir = $base . '/data/user_start_source';
    if (!is_dir($dir)) {
        return [];
    }
    $files = glob($dir . '/*.txt') ?: [];
    sort($files);
    return $files;
}
