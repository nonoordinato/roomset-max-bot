<?php
declare(strict_types=1);

/**
 * Сценарии: приветствие + кнопки (2× контакт, онлайн-каталог), уведомления в группу.
 */
final class BotHandler
{
    private const CB_CATALOG = 'catalog';
    private MaxClient $api;
    /** @var array<string, mixed> */
    private array $config;
    private string $projectRoot;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(MaxClient $api, array $config, ?string $projectRoot = null)
    {
        $this->api = $api;
        $this->config = $config;
        $this->projectRoot = $projectRoot ?? dirname(__DIR__);
    }

    /**
     * @param array<string, mixed> $update
     */
    public function handle(array $update): void
    {
        $type = $update['update_type'] ?? '';
        if ($type === 'bot_started') {
            $this->onBotStarted($update);
            return;
        }
        if ($type === 'message_callback') {
            $this->onMessageCallback($update);
            return;
        }
        if ($type === 'bot_added') {
            $this->onBotAdded($update);
            return;
        }
        if ($type === 'message_created') {
            $this->onMessageCreated($update);
        }
    }

    /**
     * @param array<string, mixed> $u
     */
    private function onBotStarted(array $u): void
    {
        $user = $u['user'] ?? null;
        if (!is_array($user) || !isset($user['user_id'])) {
            return;
        }
        $userId = (int) $user['user_id'];
        $startPayload = $this->extractStartPayloadFromBotStarted($u);
        $this->saveUserStartSource($userId, $startPayload);
        $line = (string) ($this->config['welcome_text'] ?? 'Здравствуйте!');
        $body = $this->buildWelcomeBody($line);
        $this->api->sendMessageToUser($userId, $body);

        if (!empty($this->config['group_notify_on_start'])) {
            $g = $this->resolveGroupChatId();
            if ($g !== null) {
                $name = (string) ($user['name'] ?? 'Клиент');
                $un = (string) ($user['username'] ?? '');
                $unLine = $un !== '' ? "\n@" . $un : '';
                $pay = $startPayload !== null && $startPayload !== ''
                    ? "\n**Источник:** `" . $this->esc($startPayload) . "`"
                    : '';
                $this->safeSendToGroup(
                    $g,
                    "**Новый запуск бота**\n" . $name . $unLine . "\nuser_id: `" . $userId . "`" . $pay
                );
            }
        }
    }

    /**
     * Бот добавлен в чат: при group_chat_id = 0 сохраняем id группы в data/group_chat_id
     *
     * @param array<string, mixed> $u
     */
    private function onBotAdded(array $u): void
    {
        if ($this->isChannel($u)) {
            $this->logLine('bot_added: пропущено (is_channel), не группа');
            return;
        }
        $chatId = $this->extractChatIdFromUpdate($u);
        if ($chatId === 0) {
            $this->logLine('bot_added: нет chat_id, фрагмент update: ' . $this->jsonSnippet($u));
            return;
        }
        $cfgId = (int) ($this->config['group_chat_id'] ?? 0);
        if ($cfgId !== 0) {
            $this->logLine("bot_added: в config задан group_chat_id={$cfgId}, auto-save в файл отключён");
            return;
        }
        $path = $this->groupChatIdFilePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (@file_put_contents($path, (string) $chatId . "\n") === false) {
            $this->logLine("bot_added: не удалось записать файл {$path}");
            return;
        }
        $this->logLine("bot_added: сохранён group chat_id={$chatId} в data/group_chat_id");
        $this->safeSendToGroup($chatId, 'Бот подключён к этой группе. `chat_id` сохранён для уведомлений о клиентах.');
    }

    /**
     * @param array<string, mixed> $u
     */
    private function onMessageCallback(array $u): void
    {
        $cb = $u['callback'] ?? null;
        if (!is_array($cb)) {
            return;
        }
        $callbackId = isset($cb['callback_id']) ? (string) $cb['callback_id'] : null;
        $payload = $cb['payload'] ?? '';
        if ($callbackId === null) {
            return;
        }
        if ($payload === self::CB_CATALOG) {
            $uid = (int) (is_array($cb['user'] ?? null) ? ($cb['user']['user_id'] ?? 0) : 0);
            if ($uid === 0) {
                $uid = $this->userIdFromMessage($u);
            }
            if ($uid === 0) {
                $this->api->answerCallback($callbackId, 'Не удалось определить пользователя');
                return;
            }
            $text = (string) ($this->config['catalog_text'] ?? 'Каталог пока пуст.');
            $format = (string) ($this->config['format'] ?? 'markdown');
            $this->api->sendMessageToUser($uid, [
                'text' => $text,
                'format' => $format,
            ]);
            $this->api->answerCallback($callbackId, 'Онлайн-каталог отправлен в чат');
            return;
        }
        $this->api->answerCallback($callbackId, 'OK');
    }

    /**
     * @param array<string, mixed> $u
     */
    private function onMessageCreated(array $u): void
    {
        $message = $u['message'] ?? null;
        if (!is_array($message)) {
            return;
        }
        $body = $message['body'] ?? null;
        if (!is_array($body)) {
            return;
        }
        $mid = (string) ($body['mid'] ?? '');
        $text = (string) ($body['text'] ?? '');
        if ($text !== '' && $mid === '') {
            // иногда нет mid — оставим как debug
        }
        $userId = $this->senderUserId($message);
        if ($userId === 0) {
            return;
        }
        if ($this->messageHasContact($body)) {
            $phone = $this->extractPhoneFromMessageBody($body);
            $line = 'Спасибо! Мы свяжемся с вами по телефону или в чате'
                . ($phone !== '' ? ': ' . $phone : ' — контакт получен.');
            $this->api->sendMessageToUser(
                $userId,
                ['text' => $line, 'format' => 'markdown']
            );
            $g = $this->resolveGroupChatId();
            if ($g !== null) {
                $sender = $message['sender'] ?? null;
                $cName = is_array($sender) ? (string) ($sender['name'] ?? '') : '';
                $p = $phone !== '' ? $phone : 'см. vcf в логах бота';
                $profileMd = $this->maxUserProfileMarkdownLink($userId, $cName);
                $source = $this->readUserStartSource($userId);
                $sourceLine = $source !== '' ? "\n**Источник:** `" . $this->esc($source) . "`" : '';
                $this->safeSendToGroup(
                    $g,
                    "**Контакт от клиента**\n" . $profileMd . "\n**Тел.:** " . $p . $sourceLine
                );
            } else {
                $this->logLine(
                    'Контакт от user_id=' . $userId . ' не отправлен в группу: нет data/group_chat_id и group_chat_id=0 в config. '
                    . 'Событие bot_added не пришло (перезапишите вебхук + удалите/добавьте бота в группу) или укажите group_chat_id в config.php'
                );
            }
        }
    }

    private function buildWelcomeBody(string $text): array
    {
        $format = (string) ($this->config['format'] ?? 'markdown');
        $videoToken = trim((string) ($this->config['welcome_video_token'] ?? ''));
        $attachments = [
            $this->inlineKeyboardAttachment(),
        ];
        if ($videoToken !== '') {
            array_unshift($attachments, [
                'type' => 'video',
                'payload' => ['token' => $videoToken],
            ]);
        }
        return [
            'text' => $text,
            'format' => $format,
            'attachments' => $attachments,
        ];
    }

    private function inlineKeyboardAttachment(): array
    {
        return [
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => [
                    [
                        [
                            'type' => 'request_contact',
                            'text' => 'Вышлите презентацию в чат',
                        ],
                    ],
                    [
                        [
                            'type' => 'request_contact',
                            'text' => 'Проконсультировать меня',
                        ],
                    ],
                    [
                        [
                            'type' => 'callback',
                            'text' => 'Онлайн-каталог',
                            'payload' => self::CB_CATALOG,
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $u
     */
    private function userIdFromMessage(array $u): int
    {
        $m = $u['message'] ?? null;
        if (is_array($m)) {
            $uid = $this->senderUserId($m);
            if ($uid !== 0) {
                return $uid;
            }
        }
        return 0;
    }

    /**
     * @param array<string, mixed> $message
     */
    private function senderUserId(array $message): int
    {
        $sender = $message['sender'] ?? null;
        if (is_array($sender) && isset($sender['user_id']) && empty($sender['is_bot'])) {
            return (int) $sender['user_id'];
        }
        return 0;
    }

    /**
     * @param array<string, mixed> $messageBody
     */
    private function messageHasContact(array $messageBody): bool
    {
        $atts = $messageBody['attachments'] ?? null;
        if (!is_array($atts)) {
            return false;
        }
        foreach ($atts as $a) {
            if (is_array($a) && ($a['type'] ?? '') === 'contact') {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $messageBody
     */
    private function extractPhoneFromMessageBody(array $messageBody): string
    {
        $atts = $messageBody['attachments'] ?? [];
        if (!is_array($atts)) {
            return '';
        }
        foreach ($atts as $a) {
            if (!is_array($a) || ($a['type'] ?? '') !== 'contact') {
                continue;
            }
            $p = $a['payload'] ?? [];
            if (!is_array($p)) {
                continue;
            }
            $vcf = (string) ($p['vcf_info'] ?? '');
            if ($vcf !== '' && preg_match('/TEL[^:]*:([+0-9\\s().-]+)/i', $vcf, $m)) {
                return trim($m[1]);
            }
        }
        return '';
    }

    private function esc(string $s): string
    {
        return str_replace('`', "'", $s);
    }

    /**
     * Упоминание профиля по доке MAX: [Имя](max://user/user_id), format markdown.
     *
     * @see https://dev.max.ru/docs-api (раздел «Форматирование текста»)
     */
    private function maxUserProfileMarkdownLink(int $userId, string $displayName): string
    {
        $label = trim($displayName);
        if ($label === '') {
            $label = 'Профиль в MAX';
        }
        // квадратные скобки и переносы ломают разметку [text](url)
        $label = str_replace(["\n", "\r", '[', ']', '`'], [' ', ' ', '«', '»', "'"], $label);
        if (trim($label) === '') {
            $label = 'Профиль в MAX';
        }
        return '[' . $label . '](max://user/' . $userId . ')';
    }

    private function groupChatIdFilePath(): string
    {
        return $this->projectRoot . '/data/group_chat_id';
    }

    private function userStartSourceDir(): string
    {
        return $this->projectRoot . '/data/user_start_source';
    }

    private function userStartSourceFilePath(int $userId): string
    {
        return $this->userStartSourceDir() . '/' . $userId . '.txt';
    }

    /**
     * Payload deeplink / start — чтобы в группе при контакте вывести «Источник».
     *
     * @param string|null $payload null или пустая строка = удалить сохранённое
     */
    private function saveUserStartSource(int $userId, $payload): void
    {
        $path = $this->userStartSourceFilePath($userId);
        if ($payload === null || (is_string($payload) && trim($payload) === '')) {
            if (is_file($path)) {
                @unlink($path);
            }
            return;
        }
        $dir = $this->userStartSourceDir();
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            $this->logApp("saveUserStartSource: не удалось создать каталог {$dir}");
            return;
        }
        $s = is_string($payload) ? $payload : (string) $payload;
        if (@file_put_contents($path, $s, LOCK_EX) === false) {
            $this->logApp("saveUserStartSource: не удалось записать {$path}");
        }
    }

    private function readUserStartSource(int $userId): string
    {
        $path = $this->userStartSourceFilePath($userId);
        if (!is_readable($path)) {
            return '';
        }
        return trim((string) @file_get_contents($path));
    }

    private function resolveGroupChatId(): ?int
    {
        $cfg = (int) ($this->config['group_chat_id'] ?? 0);
        if ($cfg !== 0) {
            return $cfg;
        }
        $path = $this->groupChatIdFilePath();
        if (!is_readable($path)) {
            return null;
        }
        $raw = trim((string) @file_get_contents($path));
        if ($raw === '' || !preg_match('/^-?\d+$/', $raw)) {
            return null;
        }
        $id = (int) $raw;
        return $id !== 0 ? $id : null;
    }

    private function safeSendToGroup(int $chatId, string $markdownText): void
    {
        try {
            $this->api->sendMessageToChat($chatId, [
                'text' => $markdownText,
                'format' => 'markdown',
            ]);
            $this->logLine("В группу chat_id={$chatId} отправлено сообщение");
        } catch (Throwable $e) {
            $this->logLine("Ошибка отправки в группу chat_id={$chatId}: " . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $u
     */
    private function isChannel(array $u): bool
    {
        $c = $u['is_channel'] ?? null;
        return $c === true || $c === 1 || $c === '1' || $c === 'true';
    }

    /**
     * @param array<string, mixed> $u
     */
    private function extractChatIdFromUpdate(array $u): int
    {
        if (isset($u['chat_id'])) {
            $id = (int) $u['chat_id'];
            if ($id !== 0) {
                return $id;
            }
        }
        $ch = $u['chat'] ?? null;
        if (is_array($ch) && isset($ch['chat_id'])) {
            $id = (int) $ch['chat_id'];
            return $id !== 0 ? $id : 0;
        }
        return 0;
    }

    /**
     * Метка из deep link / start. В вебхуке поле может называться не только `payload`.
     *
     * @param array<string, mixed> $u
     */
    private function extractStartPayloadFromBotStarted(array $u): ?string
    {
        $keys = ['payload', 'start_payload', 'start_param', 'ref', 'source', 'utm', 'context'];
        foreach ($keys as $k) {
            if (!array_key_exists($k, $u)) {
                continue;
            }
            $s = $this->scalarToPayloadString($u[$k]);
            if ($s !== null) {
                return $s;
            }
        }
        $user = $u['user'] ?? null;
        if (is_array($user)) {
            foreach ($keys as $k) {
                if (!array_key_exists($k, $user)) {
                    continue;
                }
                $s = $this->scalarToPayloadString($user[$k]);
                if ($s !== null) {
                    return $s;
                }
            }
        }
        $start = $u['start'] ?? null;
        if (is_array($start) && array_key_exists('payload', $start)) {
            $s = $this->scalarToPayloadString($start['payload']);
            if ($s !== null) {
                return $s;
            }
        }
        return null;
    }

    /**
     * @param mixed $v
     */
    private function scalarToPayloadString($v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_string($v) || is_int($v) || is_float($v)) {
            $t = trim((string) $v);
            return $t !== '' ? $t : null;
        }
        return null;
    }

    private function logApp(string $message): void
    {
        $log = (string) ($this->config['logfile'] ?? '');
        if ($log === '') {
            return;
        }
        $line = date('c') . ' [bot] ' . $message . "\n";
        @file_put_contents($log, $line, FILE_APPEND);
    }

    private function logLine(string $message): void
    {
        $log = (string) ($this->config['logfile'] ?? '');
        if ($log === '') {
            return;
        }
        $line = date('c') . ' [group] ' . $message . "\n";
        @file_put_contents($log, $line, FILE_APPEND);
    }

    /**
     * @param array<string, mixed> $u
     */
    private function jsonSnippet(array $u): string
    {
        $j = @json_encode($u, JSON_UNESCAPED_UNICODE);
        if (!is_string($j)) {
            return '{}';
        }
        if (strlen($j) > 800) {
            return substr($j, 0, 800) . '...';
        }
        return $j;
    }
}
