<?php
declare(strict_types=1);

/**
 * Минимальный клиент MAX Bot API для shared-хостинга (cURL, без Composer).
 * Док: https://dev.max.ru/docs-api
 */
final class MaxClient
{
    private const MEDIA_ATTACHMENT_TYPES = ['image', 'video', 'file', 'audio', 'sticker'];

    private string $apiBase;
    private string $token;
    private ?string $caBundle;
    private ?string $caRuntimePath;
    private bool $sslVerify;
    private string $projectRoot;
    private ?string $logfile = null;
    private int $logMaxBytes = 0;

    public function __construct(
        string $apiBase,
        string $token,
        ?string $caBundle = null,
        bool $sslVerify = true,
        ?string $projectRoot = null
    ) {
        $this->apiBase = rtrim($apiBase, '/');
        $this->token = $token;
        $this->projectRoot = $projectRoot ?? dirname(__DIR__);
        $this->caBundle = ($caBundle !== null && $caBundle !== '') ? $caBundle : null;
        $this->sslVerify = $sslVerify;
        $this->caRuntimePath = ($this->caBundle !== null && $this->sslVerify)
            ? self::prepareRuntimeCaFile($this->caBundle)
            : null;
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromConfig(array $config, ?string $projectRoot = null): self
    {
        $projectRoot = $projectRoot ?? dirname(__DIR__);
        $ca = trim((string) ($config['api_ca_bundle'] ?? ''));
        $resolvedCa = $ca !== '' ? self::resolveCaBundlePath($ca, $projectRoot) : null;
        $sslVerify = self::sslVerifyFromConfig($config);
        $client = new self(
            (string) ($config['api_base'] ?? 'https://platform-api2.max.ru'),
            (string) ($config['token'] ?? ''),
            $resolvedCa,
            $sslVerify,
            $projectRoot
        );
        $log = trim((string) ($config['logfile'] ?? ''));
        $client->logfile = $log !== '' ? $log : null;
        $client->logMaxBytes = self::logMaxBytesFromConfig($config);
        return $client;
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function logMaxBytesFromConfig(array $config): int
    {
        $botLog = __DIR__ . '/BotLog.php';
        if (is_readable($botLog)) {
            require_once $botLog;
            return BotLog::maxBytesFromConfig($config);
        }
        $v = (int) ($config['log_max_bytes'] ?? 5_242_880);
        if ($v <= 0) {
            return 0;
        }
        return max(262_144, min($v, 52_428_800));
    }

    private static function appendBotLog(string $path, string $line, int $maxBytes): void
    {
        $botLog = __DIR__ . '/BotLog.php';
        if (!is_readable($botLog)) {
            return;
        }
        require_once $botLog;
        BotLog::append($path, $line, $maxBytes);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function sslVerifyFromConfig(array $config): bool
    {
        return !array_key_exists('api_ssl_verify', $config) || $config['api_ssl_verify'] !== false;
    }

    /**
     * @return array{configured: bool, path: string, resolved: string, exists: bool, readable: bool, size: int|null}
     */
    public static function caBundleDiagnostics(array $config, ?string $projectRoot = null): array
    {
        $projectRoot = $projectRoot ?? dirname(__DIR__);
        $path = trim((string) ($config['api_ca_bundle'] ?? ''));
        if ($path === '') {
            return [
                'configured' => false,
                'path' => '',
                'resolved' => '',
                'exists' => false,
                'readable' => false,
                'size' => null,
            ];
        }
        $resolved = self::resolveCaBundlePath($path, $projectRoot);
        $exists = is_file($resolved);
        $readable = is_readable($resolved);
        $size = $exists ? (int) filesize($resolved) : null;
        return [
            'configured' => true,
            'path' => $path,
            'resolved' => $resolved,
            'exists' => $exists,
            'readable' => $readable,
            'size' => $size,
        ];
    }

    public static function resolveCaBundlePath(string $path, string $projectRoot): string
    {
        $path = str_replace('\\', '/', trim($path));
        $candidates = [$path];
        if ($path !== '' && $path[0] !== '/' && !preg_match('/^[A-Za-z]:\//', $path)) {
            $candidates[] = rtrim(str_replace('\\', '/', $projectRoot), '/') . '/' . ltrim($path, '/');
        }
        foreach ($candidates as $candidate) {
            $real = realpath($candidate);
            if ($real !== false && is_file($real)) {
                return $real;
            }
        }
        return $path;
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query, null);
    }

    public function postJson(string $path, array $query, ?array $body): array
    {
        return $this->request('POST', $path, $query, $body);
    }

    public function patchJson(string $path, array $query, ?array $body): array
    {
        return $this->request('PATCH', $path, $query, $body);
    }

    public function postSubscription(string $url, array $updateTypes, string $secret): array
    {
        return $this->postJson('/subscriptions', [], [
            'url' => $url,
            'update_types' => $updateTypes,
            'secret' => $secret,
        ]);
    }

    public function getSubscriptions(): array
    {
        return $this->get('/subscriptions');
    }

    /**
     * Отписка вебхука: DELETE /subscriptions?url=...
     *
     * @return array<string, mixed>
     */
    public function deleteSubscription(string $url): array
    {
        return $this->request('DELETE', '/subscriptions', ['url' => $url], null);
    }

    public function sendMessageToUser(int $userId, array $messageBody): array
    {
        return $this->sendMessageResilient('/messages', ['user_id' => $userId], $messageBody);
    }

    public function sendMessageToChat(int $chatId, array $messageBody): array
    {
        return $this->sendMessageResilient('/messages', ['chat_id' => $chatId], $messageBody);
    }

    /**
     * Убирает image/video/file/audio/sticker, оставляет клавиатуру и прочие вложения.
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>|null null — нечего убирать или после очистки нечего отправить
     */
    public static function stripMediaAttachments(array $body): ?array
    {
        $atts = $body['attachments'] ?? null;
        if (!is_array($atts) || $atts === []) {
            return null;
        }
        $kept = [];
        $stripped = 0;
        foreach ($atts as $a) {
            if (!is_array($a)) {
                continue;
            }
            $type = (string) ($a['type'] ?? '');
            if (in_array($type, self::MEDIA_ATTACHMENT_TYPES, true)) {
                $stripped++;
                continue;
            }
            $kept[] = $a;
        }
        if ($stripped === 0) {
            return null;
        }
        $out = $body;
        if ($kept === []) {
            unset($out['attachments']);
        } else {
            $out['attachments'] = $kept;
        }
        $text = trim((string) ($out['text'] ?? ''));
        if ($text === '' && empty($out['attachments'])) {
            return null;
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $body
     * @return list<array{type: string, token: string}>
     */
    public static function collectMediaTokens(array $body): array
    {
        $atts = $body['attachments'] ?? null;
        if (!is_array($atts)) {
            return [];
        }
        $out = [];
        foreach ($atts as $a) {
            if (!is_array($a)) {
                continue;
            }
            $type = (string) ($a['type'] ?? '');
            if (!in_array($type, self::MEDIA_ATTACHMENT_TYPES, true)) {
                continue;
            }
            $token = self::extractAttachmentToken($a);
            if ($token !== '') {
                $out[] = ['type' => $type, 'token' => $token];
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $attachment
     */
    private static function extractAttachmentToken(array $attachment): string
    {
        $payload = $attachment['payload'] ?? null;
        if (!is_array($payload)) {
            return '';
        }
        if (isset($payload['token']) && is_string($payload['token'])) {
            return trim($payload['token']);
        }
        return '';
    }

    /**
     * @param array<string, mixed> $messageBody
     * @return array<string, mixed>
     */
    private function sendMessageResilient(string $path, array $query, array $messageBody): array
    {
        try {
            return $this->sendMessageWithRetry($path, $query, $messageBody);
        } catch (RuntimeException $e) {
            if (!$this->isRecoverableAttachmentError($e->getMessage())) {
                throw $e;
            }
            $failedTokens = self::collectMediaTokens($messageBody);
            if ($failedTokens !== []) {
                require_once __DIR__ . '/MediaHealth.php';
                MediaHealth::record($this->projectRoot, $failedTokens, $e->getMessage());
            }
            $fallback = self::stripMediaAttachments($messageBody);
            if ($fallback === null) {
                throw $e;
            }
            $this->logMediaFallback($e->getMessage());
            return $this->sendMessageWithRetry($path, $query, $fallback);
        }
    }

    /**
     * @param array<string, mixed> $messageBody
     * @return array<string, mixed>
     */
    private function sendMessageWithRetry(string $path, array $query, array $messageBody, int $attempts = 4): array
    {
        $last = null;
        for ($i = 0; $i < $attempts; $i++) {
            try {
                return $this->postJson($path, $query, $messageBody);
            } catch (RuntimeException $e) {
                $last = $e;
                if (!$this->isAttachmentNotReady($e->getMessage()) || $i >= $attempts - 1) {
                    throw $e;
                }
                usleep(1500000 * ($i + 1));
            }
        }
        if ($last !== null) {
            throw $last;
        }
        throw new RuntimeException('sendMessageWithRetry failed');
    }

    private function isAttachmentNotReady(string $message): bool
    {
        $lower = strtolower($message);
        return strpos($lower, 'attachment.not.ready') !== false
            || strpos($lower, 'not.processed') !== false;
    }

    private function isRecoverableAttachmentError(string $message): bool
    {
        $lower = strtolower($message);
        if ($this->isAttachmentNotReady($lower)) {
            return true;
        }
        if (strpos($lower, 'file not found') !== false) {
            return true;
        }
        if (strpos($lower, 'attachment.') !== false) {
            return true;
        }
        if (strpos($lower, 'movie.access') !== false) {
            return true;
        }
        return false;
    }

    private function logMediaFallback(string $reason): void
    {
        if ($this->logfile === null) {
            return;
        }
        $line = date('c') . ' [bot] media fallback: отправка без вложений (' . $reason . ")\n";
        self::appendBotLog($this->logfile, $line, $this->logMaxBytes);
    }

    public function answerCallback(string $callbackId, ?string $notification = null, ?array $message = null): array
    {
        $q = ['callback_id' => $callbackId];
        $body = [];
        if ($notification !== null) {
            $body['notification'] = $notification;
        }
        if ($message !== null) {
            $body['message'] = $message;
        }
        return $this->postJson('/answers', $q, $body);
    }

  /**
   * @deprecated с июня 2026 MAX не поддерживает GET /chats; оставлено для совместимости.
   */
    public function listChats(int $count = 100, ?int $marker = null): array
    {
        $q = ['count' => $count];
        if ($marker !== null) {
            $q['marker'] = $marker;
        }
        return $this->get('/chats', $q);
    }

    /**
     * Информация о группе или канале (GET /chats/{chatId}).
     *
     * @return array<string, mixed>
     */
    public function getChat(int $chatId): array
    {
        if ($chatId === 0) {
            throw new InvalidArgumentException('chatId must not be 0');
        }

        return $this->get('/chats/' . rawurlencode((string) $chatId));
    }

    /**
     * Шаг 1: POST /uploads?type=image|video|file|audio
     *
     * @return array<string, mixed>
     */
    public function createUpload(string $type): array
    {
        return $this->postJson('/uploads', ['type' => $type], null);
    }

    /**
     * Шаг 2: заливка файла на url из createUpload.
     *
     * @return array{token: string|null, image_payload: array<string, mixed>|null}
     */
    private function uploadBinaryDetailed(
        string $uploadUrl,
        string $localPath,
        ?string $fallbackToken = null,
        ?string $uploadFilename = null
    ): array {
        if (!is_readable($localPath)) {
            throw new RuntimeException('Файл недоступен для чтения: ' . $localPath);
        }
        $ch = curl_init($uploadUrl);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }
        $mime = 'application/octet-stream';
        if (function_exists('mime_content_type')) {
            $detected = @mime_content_type($localPath);
            if (is_string($detected) && $detected !== '') {
                $mime = $detected;
            }
        }
        $filename = self::sanitizeUploadFilename($uploadFilename ?? basename($localPath));
        $file = new CURLFile($localPath, $mime, $filename);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => ['data' => $file],
            CURLOPT_HTTPHEADER => [
                'Authorization: ' . $this->token,
            ],
        ]);
        $this->applyCaBundle($ch);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('upload cURL: ' . $err);
        }
        if ($code < 200 || $code >= 300) {
            throw new RuntimeException('upload HTTP ' . $code . ': ' . substr($raw, 0, 500));
        }

        $parsed = $this->parseUploadPayload($raw, $fallbackToken);
        if ($parsed['token'] !== null && $parsed['token'] !== '') {
            return $parsed;
        }
        if ($parsed['image_payload'] !== null) {
            return $parsed;
        }
        $snippet = trim($raw);
        if ($snippet === '') {
            $snippet = '(пустой ответ CDN, HTTP ' . $code . ')';
        } else {
            $snippet = substr($snippet, 0, 400);
        }
        throw new RuntimeException(
            'token не найден в ответе загрузки. Ответ CDN: ' . $snippet
        );
    }

    /**
     * @return array{token: string|null, image_payload: array<string, mixed>|null}
     */
    private function parseUploadPayload(string $raw, ?string $fallbackToken): array
    {
        $result = ['token' => null, 'image_payload' => null];
        $trim = trim($raw);
        if ($trim !== '' && ($trim[0] === '{' || $trim[0] === '[')) {
            try {
                /** @var mixed $data */
                $data = json_decode($trim, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($data)) {
                    if (isset($data['photos']) && is_array($data['photos'])) {
                        $result['image_payload'] = $data;
                        $result['token'] = self::firstTokenFromPhotos($data['photos']);
                        return $result;
                    }
                    $found = self::findTokenInData($data);
                    if ($found !== null) {
                        $result['token'] = $found;
                        if (isset($data['token']) && is_string($data['token'])) {
                            $result['image_payload'] = $data;
                        }
                        return $result;
                    }
                }
            } catch (Throwable $e) {
                // ignore
            }
        }
        if (preg_match('/<token>([^<]+)<\/token>/i', $raw, $m)) {
            $result['token'] = trim($m[1]);
            return $result;
        }
        if ($this->isCdnUploadSuccess($raw) && $fallbackToken !== null && $fallbackToken !== '') {
            $result['token'] = $fallbackToken;
        }
        return $result;
    }

    /**
     * @param array<mixed> $photos
     */
    private static function firstTokenFromPhotos(array $photos): ?string
    {
        foreach ($photos as $entry) {
            if (is_array($entry) && isset($entry['token']) && is_string($entry['token']) && $entry['token'] !== '') {
                return $entry['token'];
            }
            if (is_string($entry) && $entry !== '') {
                return $entry;
            }
        }
        return null;
    }

    /**
     * Код для поля в админке — всегда один token (для фото извлекается из photos в ответе CDN).
     */
    public function uploadLocalFile(string $type, string $localPath, ?string $uploadFilename = null): string
    {
        $result = $this->uploadLocalFileDetailed($type, $localPath, $uploadFilename);
        return $result['code'];
    }

    /**
     * @return array{code: string, type: string}
     */
    public function uploadLocalFileDetailed(string $type, string $localPath, ?string $uploadFilename = null): array
    {
        $step1 = $this->createUpload($type);
        $url = (string) ($step1['url'] ?? '');
        if ($url === '') {
            throw new RuntimeException('В ответе /uploads нет url');
        }
        $preToken = null;
        if (isset($step1['token']) && is_string($step1['token']) && $step1['token'] !== '') {
            $preToken = $step1['token'];
        }
        if ($preToken === null) {
            $preToken = self::extractTokenFromUploadUrl($url);
        }
        $uploaded = $this->uploadBinaryDetailed($url, $localPath, $preToken, $uploadFilename);
        $token = $uploaded['token'] ?? '';
        if ($token === '') {
            throw new RuntimeException('token не найден в ответе загрузки');
        }
        return ['code' => $token, 'type' => $type];
    }

    private static function sanitizeUploadFilename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[^\p{L}\p{N}.\-()\s]+/u', '_', $name) ?? '';
        $name = trim($name, "._ \t\n\r\0\x0B");
        if ($name === '' || $name === '.' || $name === '..') {
            return 'document';
        }
        return $name;
    }

    /**
     * @param array<mixed> $data
     */
    private static function findTokenInData(array $data): ?string
    {
        if (isset($data['token']) && is_string($data['token']) && $data['token'] !== '') {
            return $data['token'];
        }
        foreach ($data as $value) {
            if (!is_array($value)) {
                continue;
            }
            $nested = self::findTokenInData($value);
            if ($nested !== null) {
                return $nested;
            }
        }
        return null;
    }

    private function isCdnUploadSuccess(string $raw): bool
    {
        $trim = trim($raw);
        if ($trim === '') {
            return true;
        }
        return (bool) preg_match('/<retval>\s*1\s*<\/retval>/i', $raw);
    }

    public static function extractTokenFromUploadUrl(string $url): ?string
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (!is_string($query) || $query === '') {
            return null;
        }
        parse_str($query, $params);
        if (!is_array($params)) {
            return null;
        }
        foreach (['token', 'filetoken', 'file_token'] as $key) {
            if (!isset($params[$key]) || !is_string($params[$key])) {
                continue;
            }
            $value = trim($params[$key]);
            if ($value !== '') {
                return $value;
            }
        }
        return null;
    }

    private function request(string $method, string $path, array $query, ?array $body): array
    {
        try {
            return $this->requestCurl($method, $path, $query, $body);
        } catch (RuntimeException $e) {
            if ($this->sslVerify && self::isSslError($e->getMessage())) {
                throw new RuntimeException(
                    'SSL: не удалось проверить сертификат platform-api2.max.ru. '
                    . 'В config.php укажите api_ssl_verify => false или установите сертификаты НУЦ Минцифры. '
                    . 'Технически: ' . $e->getMessage()
                );
            }
            throw $e;
        }
    }

    private function requestCurl(string $method, string $path, array $query, ?array $body): array
    {
        $url = $this->apiBase . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('curl_init failed');
        }

        $headers = [
            'Authorization: ' . $this->token,
            'Accept: application/json',
        ];

        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } else {
            $payload = null;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
        ]);

        if ($body !== null && in_array($method, ['POST', 'PATCH', 'PUT'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        }

        $this->applyCaBundle($ch);

        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('cURL: ' . $err);
        }

        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if ($code < 200 || $code >= 300) {
            $msg = $data['message'] ?? $raw;
            throw new RuntimeException("MAX API HTTP $code: " . (is_string($msg) ? $msg : $raw));
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestStream(string $method, string $path, array $query, ?array $body): array
    {
        $url = $this->apiBase . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $headers = [
            'Authorization: ' . $this->token,
            'Accept: application/json',
        ];
        $payload = null;
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }

        $http = [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'timeout' => 25,
            'ignore_errors' => true,
        ];
        if ($payload !== null && in_array($method, ['POST', 'PATCH', 'PUT'], true)) {
            $http['content'] = $payload;
        }

        $ssl = [
            'verify_peer' => $this->sslVerify,
            'verify_peer_name' => $this->sslVerify,
            'peer_name' => parse_url($this->apiBase, PHP_URL_HOST) ?: 'platform-api2.max.ru',
        ];
        if ($this->sslVerify && $this->caRuntimePath !== null && is_readable($this->caRuntimePath)) {
            $ssl['cafile'] = $this->caRuntimePath;
        }

        $ctx = stream_context_create(['http' => $http, 'ssl' => $ssl]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            $err = error_get_last();
            throw new RuntimeException('stream: ' . ($err['message'] ?? 'request failed'));
        }

        $code = 0;
        if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) {
            $code = (int) $m[1];
        }

        $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        if ($code < 200 || $code >= 300) {
            $msg = $data['message'] ?? $raw;
            throw new RuntimeException("MAX API HTTP $code: " . (is_string($msg) ? $msg : $raw));
        }

        return is_array($data) ? $data : [];
    }

    private static function isSslError(string $message): bool
    {
        $lower = strtolower($message);
        return strpos($lower, 'ssl') !== false
            || strpos($lower, 'certificate') !== false
            || strpos($lower, 'unable to get local issuer') !== false;
    }

    private function applyCaBundle($ch): void
    {
        if (!$this->sslVerify) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            return;
        }
        if ($this->caRuntimePath === null || $this->caRuntimePath === '') {
            return;
        }
        if (!is_file($this->caRuntimePath) || !is_readable($this->caRuntimePath)) {
            throw new RuntimeException(
                'api_ca_bundle: runtime PEM недоступен: ' . $this->caRuntimePath
            );
        }
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($ch, CURLOPT_CAINFO, $this->caRuntimePath);
    }

    private static function prepareRuntimeCaFile(string $bundlePath): string
    {
        if (!is_file($bundlePath) || !is_readable($bundlePath)) {
            throw new RuntimeException(
                'api_ca_bundle: файл не найден или PHP не может его прочитать: ' . $bundlePath
            );
        }
        $pem = self::loadCaPemContent($bundlePath);
        if ($pem === '') {
            throw new RuntimeException(
                'api_ca_bundle: в файле нет PEM-сертификатов (' . $bundlePath . ')'
            );
        }
        $chain = self::fetchMaxApiChainPem();
        if ($chain !== '') {
            $pem = trim($pem) . "\n" . $chain;
        }
        $dir = dirname($bundlePath);
        $pemBlock = trim($pem) . "\n";
        $candidates = [
            $dir . '/.runtime-ca.pem',
        ];
        $dataCache = dirname($dir) . '/data/cache/runtime-ca.pem';
        $cacheDir = dirname($dataCache);
        if (is_dir($cacheDir) || @mkdir($cacheDir, 0755, true)) {
            $candidates[] = $dataCache;
        }
        foreach ($candidates as $runtimePath) {
            if (@file_put_contents($runtimePath, $pemBlock) !== false) {
                return $runtimePath;
            }
        }
        throw new RuntimeException(
            'api_ca_bundle: не удалось записать runtime PEM (проверьте права на certs/ и data/cache/)'
        );
    }

    private static function fetchMaxApiChainPem(): string
    {
        $ctx = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'capture_peer_cert_chain' => true,
                'verify_peer' => false,
                'verify_peer_name' => false,
                'SNI_enabled' => true,
                'peer_name' => 'platform-api2.max.ru',
            ],
        ]);
        $socket = @stream_socket_client(
            'ssl://platform-api2.max.ru:443',
            $errno,
            $errstr,
            15,
            STREAM_CLIENT_CONNECT,
            $ctx
        );
        if ($socket === false) {
            return '';
        }
        $params = stream_context_get_params($socket);
        fclose($socket);

        $pem = '';
        $export = static function ($cert) use (&$pem): void {
            if ($cert === false || $cert === null) {
                return;
            }
            $out = '';
            if (@openssl_x509_export($cert, $out)) {
                $pem .= trim($out) . "\n";
            }
        };
        foreach ($params['options']['ssl']['peer_certificate_chain'] ?? [] as $cert) {
            $export($cert);
        }
        return trim($pem);
    }

    public static function loadCaPemContent(string $path): string
    {
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return '';
        }
        if (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
            $raw = substr($raw, 3);
        }
        $raw = str_replace("\r\n", "\n", str_replace("\r", "\n", $raw));
        if (strpos($raw, '-----BEGIN CERTIFICATE-----') === false) {
            return '';
        }
        return $raw;
    }
}
