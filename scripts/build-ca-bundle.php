<?php
declare(strict_types=1);

/**
 * Сборка certs/ca-minimal.pem и ca-bundle.pem.
 * php scripts/build-ca-bundle.php
 *
 * Использует официальные PEM с gu-st.ru (не конвертацию .cer).
 */

$root = dirname(__DIR__);
$certsDir = $root . '/certs';
$minimalFile = $certsDir . '/ca-minimal.pem';
$outFile = $certsDir . '/ca-bundle.pem';

if (!is_dir($certsDir) && !mkdir($certsDir, 0755, true) && !is_dir($certsDir)) {
    fwrite(STDERR, "Не удалось создать $certsDir\n");
    exit(1);
}

$sources = [
    'root' => 'https://gu-st.ru/content/lending/russian_trusted_root_ca_pem.crt',
    'sub' => 'https://gu-st.ru/content/lending/russian_trusted_sub_ca_pem.crt',
    'combined' => 'https://gu-st.ru/content/Other/doc/russiantrustedca.pem',
];

$mozillaUrls = [
    'https://curl.se/ca/cacert.pem',
    'https://curl.haxx.se/ca/cacert.pem',
];

function downloadPem(string $url): string
{
    $ctx = stream_context_create(['http' => ['timeout' => 60], 'ssl' => ['verify_peer' => true]]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data === false || strpos($data, '-----BEGIN CERTIFICATE-----') === false) {
        throw new RuntimeException("Не удалось загрузить PEM: $url");
    }
    return normalizePem($data);
}

function cerToPem(string $cerPath): string
{
    $raw = file_get_contents($cerPath);
    if ($raw === false) {
        throw new RuntimeException("Не прочитан: $cerPath");
    }
    $pem = @openssl_x509_read($raw);
    if ($pem === false) {
        $pem = @openssl_x509_read('data://text/plain;base64,' . base64_encode($raw));
    }
    if ($pem === false) {
        throw new RuntimeException("Не распознан сертификат: $cerPath");
    }
    $out = '';
    if (!openssl_x509_export($pem, $out)) {
        throw new RuntimeException("Не экспортирован: $cerPath");
    }
    return trim($out);
}

function normalizePem(string $data): string
{
    $data = str_replace("\r\n", "\n", str_replace("\r", "\n", $data));
    if (strncmp($data, "\xEF\xBB\xBF", 3) === 0) {
        $data = substr($data, 3);
    }
    return trim($data);
}

function loadPemWithFallback(string $pemUrl, string $cerUrl, string $tmpDir, string $name): string
{
    try {
        return downloadPem($pemUrl);
    } catch (Throwable $e) {
        echo "  fallback .cer: $name\n";
        $cerPath = $tmpDir . '/' . $name . '.cer';
        $ctx = stream_context_create(['http' => ['timeout' => 60], 'ssl' => ['verify_peer' => true]]);
        $data = @file_get_contents($cerUrl, false, $ctx);
        if ($data === false) {
            throw new RuntimeException("Не удалось загрузить $name");
        }
        file_put_contents($cerPath, $data);
        return cerToPem($cerPath);
    }
}

$tmp = sys_get_temp_dir() . '/max-bot-ca-build';
if (!is_dir($tmp) && !mkdir($tmp, 0755, true) && !is_dir($tmp)) {
    fwrite(STDERR, "Не удалось создать $tmp\n");
    exit(1);
}

echo "Скачивание сертификатов НУЦ...\n";
try {
    $rootPem = loadPemWithFallback(
        $sources['root'],
        'https://gu-st.ru/content/Other/doc/russian_trusted_root_ca.cer',
        $tmp,
        'root'
    );
    echo "  OK: root\n";
    $subPem = loadPemWithFallback(
        $sources['sub'],
        'https://gu-st.ru/content/Other/doc/russian_trusted_sub_ca.cer',
        $tmp,
        'sub'
    );
    echo "  OK: sub\n";
    $combinedPem = downloadPem($sources['combined']);
    echo "  OK: combined\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$mozilla = '';
foreach ($mozillaUrls as $url) {
    $ctx = stream_context_create(['http' => ['timeout' => 60], 'ssl' => ['verify_peer' => true]]);
    $data = @file_get_contents($url, false, $ctx);
    if ($data !== false && strpos($data, 'BEGIN CERTIFICATE') !== false) {
        $mozilla = trim(str_replace("\r\n", "\n", $data));
        echo "  OK: Mozilla CA\n";
        break;
    }
}
if ($mozilla === '') {
    fwrite(STDERR, "Не удалось скачать Mozilla CA bundle\n");
    exit(1);
}

// Для MAX API: sub + root (порядок важен для части сборок OpenSSL).
$minimal = implode("\n", [$subPem, $rootPem, '']);
file_put_contents($minimalFile, $minimal);

$bundle = implode("\n", [$subPem, $rootPem, $combinedPem, $mozilla, '']);
file_put_contents($outFile, $bundle);

echo "\nГотово:\n";
echo '  ' . $minimalFile . ' (' . filesize($minimalFile) . " байт)\n";
echo '  ' . $outFile . ' (' . filesize($outFile) . " байт)\n";
echo "\nconfig.php:\n";
echo "  'api_ca_bundle' => __DIR__ . '/certs/ca-minimal.pem',\n";
