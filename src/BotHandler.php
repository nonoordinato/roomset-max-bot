<?php
declare(strict_types=1);

require_once __DIR__ . '/UserStore.php';
require_once __DIR__ . '/BitrixClient.php';
require_once __DIR__ . '/MessageBuilder.php';
require_once __DIR__ . '/DripCampaign.php';
require_once __DIR__ . '/FunnelContent.php';
require_once __DIR__ . '/TestMode.php';

/**
 * Воронка: старт → контакт → шоурум + меню; Битрикс24; уведомления в группу.
 */
final class BotHandler
{
    private const CB_CATALOG = 'catalog';
    private const MENU_PAYLOAD_PREFIX = 'menu:';
    private MaxClient $api;
    /** @var array<string, mixed> */
    private array $config;
    private string $projectRoot;
    private UserStore $userStore;
    private BitrixClient $bitrix;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(MaxClient $api, array $config, ?string $projectRoot = null)
    {
        $this->api = $api;
        $this->config = $config;
        $this->projectRoot = $projectRoot ?? dirname(__DIR__);
        $this->userStore = new UserStore($this->projectRoot);
        $this->bitrix = new BitrixClient();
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
        $this->userStore->touchStarted($userId);
        $line = (string) ($this->config['welcome_text'] ?? 'Здравствуйте!');
        $body = $this->buildWelcomeBody($line);
        $this->api->sendMessageToUser($userId, $body);

        if (TestMode::isEnabled($this->projectRoot)) {
            $this->runTestFunnel($userId);
        }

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
        if ($payload === self::CB_CATALOG || str_starts_with((string) $payload, self::MENU_PAYLOAD_PREFIX)) {
            $uid = (int) (is_array($cb['user'] ?? null) ? ($cb['user']['user_id'] ?? 0) : 0);
            if ($uid === 0) {
                $uid = $this->userIdFromMessage($u);
            }
            if ($uid === 0) {
                $this->api->answerCallback($callbackId, 'Не удалось определить пользователя');
                return;
            }
            $buttonId = $payload === self::CB_CATALOG
                ? 'catalog'
                : substr((string) $payload, strlen(self::MENU_PAYLOAD_PREFIX));
            $this->handleMenuButtonReply($uid, $buttonId);
            $this->api->answerCallback($callbackId, 'Сообщение отправлено');
            return;
        }
        $dripAction = MessageBuilder::parseDripActionPayload((string) $payload);
        if ($dripAction !== null) {
            $uid = (int) (is_array($cb['user'] ?? null) ? ($cb['user']['user_id'] ?? 0) : 0);
            if ($uid === 0) {
                $uid = $this->userIdFromMessage($u);
            }
            if ($uid === 0) {
                $this->api->answerCallback($callbackId, 'Не удалось определить пользователя');
                return;
            }
            $this->handleDripActionCallback(
                $uid,
                $dripAction['step_id'],
                $dripAction['index'],
                $callbackId
            );
            return;
        }
        $this->api->answerCallback($callbackId, 'OK');
    }

    private function handleDripActionCallback(int $userId, string $stepId, int $buttonIndex, string $callbackId): void
    {
        $drip = new DripCampaign($this->projectRoot, $this->userStore, $this->config);
        $step = $drip->findStepById($stepId);
        if ($step === null) {
            $this->api->answerCallback($callbackId, 'Сообщение устарело');
            return;
        }
        $actionButtons = $step['action_buttons'] ?? [];
        if (!is_array($actionButtons) || !isset($actionButtons[$buttonIndex])) {
            $this->api->answerCallback($callbackId, 'Кнопка недоступна');
            return;
        }
        /** @var array<string, mixed> $btn */
        $btn = $actionButtons[$buttonIndex];
        $buttonText = trim((string) ($btn['text'] ?? ''));
        $notify = trim((string) ($btn['notify'] ?? ''));
        if ($notify === '') {
            $notify = $buttonText !== '' ? $buttonText : 'Запрос от клиента';
        }
        $reply = trim((string) ($btn['reply'] ?? ''));
        if ($reply === '') {
            $reply = trim((string) ($this->config['drip_action_default_reply'] ?? ''));
        }
        if ($reply === '') {
            $reply = 'Спасибо! Менеджер свяжется с вами в ближайшее время.';
        }

        $format = (string) ($this->config['format'] ?? 'markdown');
        $this->api->sendMessageToUser($userId, ['text' => $reply, 'format' => $format]);

        $profile = $this->userStore->load($userId);
        $cName = is_array($profile) ? trim((string) ($profile['contact_name'] ?? '')) : '';
        $phone = is_array($profile) ? trim((string) ($profile['contact_phone'] ?? '')) : '';
        $g = $this->resolveGroupChatId();
        if ($g !== null) {
            $profileMd = $this->maxUserProfileMarkdownLink($userId, $cName);
            $p = $phone !== '' ? $phone : 'не указан';
            $btnLine = $buttonText !== '' ? "\n**Кнопка:** " . $buttonText : '';
            $this->safeSendToGroup(
                $g,
                '**' . $notify . "**\n**Рассылка:** `" . $this->esc($stepId) . '`' . $btnLine
                . "\n" . $profileMd . "\n**Тел.:** " . $p
            );
        } else {
            $this->logLine(
                'CTA рассылки от user_id=' . $userId . ' не отправлен в группу: нет group_chat_id'
            );
        }

        $this->logLine('[drip-cta] user_id=' . $userId . ' step=' . $stepId . ' btn=' . $buttonIndex);
        $this->api->answerCallback($callbackId, 'Принято');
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
            $this->onContactReceived($userId, $message, $body);
        }
    }

    /**
     * @param array<string, mixed> $message
     * @param array<string, mixed> $body
     */
    private function onContactReceived(int $userId, array $message, array $body): void
    {
        $phone = $this->extractPhoneFromMessageBody($body);
        $sender = $message['sender'] ?? null;
        $cName = is_array($sender) ? (string) ($sender['name'] ?? '') : '';
        $source = $this->readUserStartSource($userId);
        $firstContact = !$this->userStore->hasContact($userId);

        $thanks = 'Спасибо! Мы свяжемся с вами по телефону или в чате'
            . ($phone !== '' ? ': ' . $phone : ' — контакт получен.');
        $this->api->sendMessageToUser($userId, ['text' => $thanks, 'format' => 'markdown']);

        $this->userStore->markContact($userId, $cName, $phone);

        if (TestMode::isEnabled($this->projectRoot)) {
            $this->runTestFunnel($userId);
        } elseif ($firstContact) {
            if ($this->isFunnelStepEnabled('showroom_enabled')) {
                $this->sendShowroomToUser($userId);
            }
            if ($this->isFunnelStepEnabled('menu_enabled')) {
                $this->sendPostContactMenu($userId);
            }
            $this->createBitrixLeadIfConfigured($userId, $cName, $phone, $source);
        }

        $g = $this->resolveGroupChatId();
        if ($g !== null) {
            $p = $phone !== '' ? $phone : 'см. vcf в логах бота';
            $profileMd = $this->maxUserProfileMarkdownLink($userId, $cName);
            $sourceLine = $source !== '' ? "\n**Источник:** `" . $this->esc($source) . "`" : '';
            $this->safeSendToGroup(
                $g,
                "**Контакт от клиента**\n" . $profileMd . "\n**Тел.:** " . $p . $sourceLine
            );
        } elseif ($firstContact) {
            $this->logLine(
                'Контакт от user_id=' . $userId . ' не отправлен в группу: нет data/group_chat_id и group_chat_id=0 в config. '
                . 'Событие bot_added не пришло (перезапишите вебхук + удалите/добавьте бота в группу) или укажите group_chat_id в config.php'
            );
        }
    }

    private function isFunnelStepEnabled(string $key): bool
    {
        if (!array_key_exists($key, $this->config)) {
            return true;
        }
        return !empty($this->config[$key]);
    }

    private function runTestFunnel(int $userId): void
    {
        $this->logLine('[test] полная воронка user_id=' . $userId);
        $this->sendShowroomToUser($userId);
        $this->sendPostContactMenu($userId);
        $drip = new DripCampaign($this->projectRoot, $this->userStore, $this->config);
        $drip->sendAllStepsToUser($this->api, $userId);
    }

    private function sendShowroomToUser(int $userId): void
    {
        $format = (string) ($this->config['format'] ?? 'markdown');
        $text = (string) ($this->config['showroom_text'] ?? '');
        $text = $this->appendFollowUpText($text);
        $images = $this->config['showroom_image_tokens'] ?? [];
        if (!is_array($images)) {
            $images = [];
        }
        $video = (string) ($this->config['showroom_video_token'] ?? '');
        $bodies = MessageBuilder::buildBodiesWithMedia(
            $text,
            $format,
            array_map('strval', $images),
            $video,
            ''
        );
        if ($bodies === [] && $text !== '') {
            $bodies = [MessageBuilder::text($text, $format)];
        }
        foreach ($bodies as $body) {
            if (($body['text'] ?? '') === '' && empty($body['attachments'])) {
                continue;
            }
            try {
                $this->api->sendMessageToUser($userId, $body);
            } catch (Throwable $e) {
                $this->logLine('Сообщение после контакта user_id=' . $userId . ': ' . $e->getMessage());
            }
        }
    }

    private function appendFollowUpText(string $text): string
    {
        $template = trim((string) ($this->config['discount_text'] ?? ''));
        if ($template === '') {
            return $text;
        }
        $line = MessageBuilder::substitutePlaceholders($template, [
            'percent' => (string) ((int) ($this->config['discount_percent'] ?? 0)),
            'days' => (string) ((int) ($this->config['discount_days'] ?? 0)),
        ]);
        return $text === '' ? $line : $text . "\n\n" . $line;
    }

    private function sendPostContactMenu(int $userId): void
    {
        $rows = $this->postContactMenuRows();
        if ($rows === []) {
            return;
        }
        $format = (string) ($this->config['format'] ?? 'markdown');
        $this->api->sendMessageToUser($userId, MessageBuilder::text(
            (string) ($this->config['post_contact_menu_hint'] ?? 'Выберите действие:'),
            $format,
            [MessageBuilder::inlineKeyboard($rows)]
        ));
    }

    /**
     * @return list<list<array<string, mixed>>>
     */
    private function postContactMenuRows(): array
    {
        $rows = [];
        foreach (FunnelContent::resolveMenuButtons($this->config) as $btn) {
            $label = trim((string) ($btn['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $kind = (string) ($btn['kind'] ?? 'link');
            if ($kind === 'link') {
                $url = trim((string) ($btn['url'] ?? ''));
                if ($url === '') {
                    continue;
                }
                $rows[] = [[
                    'type' => 'link',
                    'text' => $label,
                    'url' => $url,
                ]];
                continue;
            }
            $id = trim((string) ($btn['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $payload = $id === 'catalog' ? self::CB_CATALOG : self::MENU_PAYLOAD_PREFIX . $id;
            $rows[] = [[
                'type' => 'callback',
                'text' => $label,
                'payload' => $payload,
            ]];
        }
        return $rows;
    }

    private function handleMenuButtonReply(int $userId, string $buttonId): void
    {
        $button = $this->findMenuButton($buttonId);
        if ($button === null) {
            $this->logLine('Кнопка меню не найдена: ' . $buttonId);
            return;
        }
        if (($button['kind'] ?? '') === 'link') {
            return;
        }
        $this->sendMenuButtonReply($userId, $button);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findMenuButton(string $buttonId): ?array
    {
        foreach (FunnelContent::resolveMenuButtons($this->config) as $btn) {
            if ((string) ($btn['id'] ?? '') === $buttonId) {
                return $btn;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $button
     */
    private function sendMenuButtonReply(int $userId, array $button): void
    {
        $format = (string) ($this->config['format'] ?? 'markdown');
        $mode = (string) ($button['reply_mode'] ?? 'text');
        if ($mode === 'file') {
            $fileToken = trim((string) ($button['reply_file_token'] ?? ''));
            if ($fileToken !== '') {
                $this->api->sendMessageToUser($userId, MessageBuilder::text(
                    (string) ($button['reply_file_caption'] ?? ''),
                    $format,
                    [['type' => 'file', 'payload' => ['token' => $fileToken]]]
                ));
                return;
            }
        }
        if ($mode === 'url') {
            $url = trim((string) ($button['reply_url'] ?? ''));
            if ($url !== '') {
                $caption = (string) ($button['reply_url_caption'] ?? '');
                $this->api->sendMessageToUser($userId, [
                    'text' => $caption !== '' ? $caption . "\n" . $url : $url,
                    'format' => $format,
                ]);
                return;
            }
        }
        $text = trim((string) ($button['reply_text'] ?? ''));
        if ($text !== '') {
            $this->api->sendMessageToUser($userId, ['text' => $text, 'format' => $format]);
            return;
        }
        $this->api->sendMessageToUser($userId, ['text' => 'Содержимое кнопки пока не настроено.', 'format' => $format]);
    }

    private function createBitrixLeadIfConfigured(int $userId, string $name, string $phone, string $source): void
    {
        $webhook = trim((string) ($this->config['bitrix24_webhook_url'] ?? ''));
        if ($webhook === '') {
            return;
        }
        $title = (string) ($this->config['bitrix_lead_title'] ?? 'Лид из MAX');
        $profile = 'max://user/' . $userId;
        $comments = "MAX user_id: {$userId}\nПрофиль: {$profile}";
        if ($source !== '') {
            $comments .= "\nИсточник: {$source}";
        }
        $fields = [
            'TITLE' => $title,
            'NAME' => $name !== '' ? $name : 'Клиент MAX',
            'COMMENTS' => $comments,
        ];
        if ($phone !== '') {
            $fields['PHONE'] = [['VALUE' => $phone, 'VALUE_TYPE' => 'WORK']];
        }
        $sourceId = trim((string) ($this->config['bitrix_source_id'] ?? ''));
        if ($sourceId !== '') {
            $fields['SOURCE_ID'] = $sourceId;
        }
        $sourceDesc = trim((string) ($this->config['bitrix_source_description'] ?? ''));
        if ($sourceDesc !== '') {
            $fields['SOURCE_DESCRIPTION'] = $source !== '' ? $sourceDesc . ': ' . $source : $sourceDesc;
        }
        try {
            $this->bitrix->addLead($webhook, $fields);
            $this->logApp('Bitrix lead created for user_id=' . $userId);
        } catch (Throwable $e) {
            $this->logApp('Bitrix error user_id=' . $userId . ': ' . $e->getMessage());
        }
    }

    private function buildWelcomeBody(string $text): array
    {
        $format = (string) ($this->config['format'] ?? 'markdown');
        $attachments = [
            $this->inlineKeyboardAttachment(),
        ];
        $videoToken = trim((string) ($this->config['welcome_video_token'] ?? ''));
        if ($videoToken !== '') {
            array_unshift($attachments, [
                'type' => 'video',
                'payload' => ['token' => $videoToken],
            ]);
        }
        $imageToken = trim((string) ($this->config['welcome_image_token'] ?? ''));
        if ($imageToken !== '') {
            $imageAtt = MessageBuilder::imageAttachmentFromCode($imageToken);
            if ($imageAtt !== null) {
                array_unshift($attachments, $imageAtt);
            }
        }
        return [
            'text' => $text,
            'format' => $format,
            'attachments' => $attachments,
        ];
    }

    private function inlineKeyboardAttachment(): array
    {
        $labels = $this->config['start_contact_buttons'] ?? null;
        if (!is_array($labels) || $labels === []) {
            $labels = ['Узнать цены', 'Выслать примеры работ'];
        }
        $rows = [];
        foreach ($labels as $label) {
            $t = trim((string) $label);
            if ($t === '') {
                continue;
            }
            $rows[] = [
                [
                    'type' => 'request_contact',
                    'text' => $t,
                ],
            ];
        }
        if ($rows === []) {
            $rows = [
                [
                    [
                        'type' => 'request_contact',
                        'text' => 'Оставить контакт',
                    ],
                ],
            ];
        }
        return [
            'type' => 'inline_keyboard',
            'payload' => [
                'buttons' => $rows,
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
        require_once __DIR__ . '/BotLog.php';
        $line = date('c') . ' [bot] ' . $message . "\n";
        BotLog::append($log, $line, BotLog::maxBytesFromConfig($this->config));
    }

    private function logLine(string $message): void
    {
        $log = (string) ($this->config['logfile'] ?? '');
        if ($log === '') {
            return;
        }
        require_once __DIR__ . '/BotLog.php';
        $line = date('c') . ' [group] ' . $message . "\n";
        BotLog::append($log, $line, BotLog::maxBytesFromConfig($this->config));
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
