<?php
declare(strict_types=1);

/**
 * Тексты и медиа воронки — data/funnel.json (редактируется в админке).
 * Секреты и техника — config.php.
 */
final class FunnelContent
{
    public const MAX_MENU_BUTTONS = 4;

    /** @var list<string> */
    private const KEYS = [
        'welcome_text',
        'start_contact_buttons',
        'format',
        'welcome_image_token',
        'welcome_video_token',
        'showroom_text',
        'showroom_image_tokens',
        'showroom_video_token',
        'discount_percent',
        'discount_days',
        'discount_text',
        'post_contact_menu_hint',
        'menu_buttons',
        'showroom_enabled',
        'menu_enabled',
    ];

    /** Устаревшие поля каталога/канала — только чтение из старого funnel.json */
    private const LEGACY_MENU_KEYS = [
        'catalog_button_text',
        'catalog_mode',
        'catalog_pdf_url',
        'catalog_link_text',
        'catalog_file_token',
        'catalog_file_caption',
        'catalog_text',
        'channel_url',
        'channel_button_text',
    ];

    public static function filePath(string $projectRoot): string
    {
        return rtrim($projectRoot, '/\\') . '/data/funnel.json';
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function mergeConfig(array $config, string $projectRoot): array
    {
        $path = self::filePath($projectRoot);
        if (!is_readable($path)) {
            return $config;
        }
        $funnel = self::loadRaw($path);
        if ($funnel === []) {
            return $config;
        }
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $funnel)) {
                $config[$key] = $funnel[$key];
            }
        }
        foreach (self::LEGACY_MENU_KEYS as $key) {
            if (array_key_exists($key, $funnel)) {
                $config[$key] = $funnel[$key];
            }
        }
        return self::withMenuButtons($config);
    }

    /**
     * Override воронки из settings_json дилера (только известные ключи).
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    public static function mergeDealerOverrides(array $config, array $settings): array
    {
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $settings)) {
                $config[$key] = $settings[$key];
            }
        }
        foreach (self::LEGACY_MENU_KEYS as $key) {
            if (array_key_exists($key, $settings)) {
                $config[$key] = $settings[$key];
            }
        }
        if (isset($settings['address_block']) && is_string($settings['address_block'])) {
            $config['address_block'] = $settings['address_block'];
        }

        return self::withMenuButtons($config);
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function loadForAdmin(string $path, array $config): array
    {
        $defaults = self::defaultsFromConfig($config);
        if (!is_readable($path)) {
            return $defaults;
        }
        $raw = self::loadRaw($path);
        return self::withMenuButtons(array_merge($defaults, $raw));
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function save(string $path, array $data): void
    {
        $out = self::normalize($data);
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать data/');
        }
        $json = json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('json_encode funnel failed');
        }
        if (@file_put_contents($path, $json, LOCK_EX) === false) {
            throw new RuntimeException('Не удалось записать funnel.json');
        }
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public static function fromPost(array $post): array
    {
        $buttonsRaw = (string) ($post['start_contact_buttons'] ?? '');
        $buttons = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $buttonsRaw) ?: [])));
        if ($buttons === []) {
            $buttons = ['Узнать цены', 'Выслать примеры работ'];
        }

        $showroomImgRaw = (string) ($post['showroom_image_tokens'] ?? '');
        $showroomImages = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $showroomImgRaw) ?: [])));

        $menuButtons = self::menuButtonsFromPost($post);

        return self::normalize([
            'welcome_text' => (string) ($post['welcome_text'] ?? ''),
            'start_contact_buttons' => $buttons,
            'format' => (string) ($post['format'] ?? 'markdown'),
            'welcome_image_token' => trim((string) ($post['welcome_image_token'] ?? '')),
            'welcome_video_token' => trim((string) ($post['welcome_video_token'] ?? '')),
            'showroom_text' => (string) ($post['showroom_text'] ?? ''),
            'showroom_image_tokens' => $showroomImages,
            'showroom_video_token' => trim((string) ($post['showroom_video_token'] ?? '')),
            'discount_percent' => max(0, (int) ($post['discount_percent'] ?? 0)),
            'discount_days' => max(0, (int) ($post['discount_days'] ?? 0)),
            'discount_text' => (string) ($post['discount_text'] ?? ''),
            'post_contact_menu_hint' => (string) ($post['post_contact_menu_hint'] ?? ''),
            'menu_buttons' => $menuButtons,
            'showroom_enabled' => !empty($post['showroom_enabled']),
            'menu_enabled' => !empty($post['menu_enabled']),
        ]);
    }

    /**
     * @param array<string, mixed> $post
     * @return list<array<string, mixed>>
     */
    public static function menuButtonsFromPost(array $post): array
    {
        $labels = $post['menu_btn_label'] ?? [];
        $kinds = $post['menu_btn_kind'] ?? [];
        $urls = $post['menu_btn_url'] ?? [];
        $replyModes = $post['menu_btn_reply_mode'] ?? [];
        $replyTexts = $post['menu_btn_reply_text'] ?? [];
        $replyUrlCaptions = $post['menu_btn_reply_url_caption'] ?? [];
        $replyUrls = $post['menu_btn_reply_url'] ?? [];
        $replyFileTokens = $post['menu_btn_reply_file_token'] ?? [];
        $replyFileCaptions = $post['menu_btn_reply_file_caption'] ?? [];
        $out = [];
        for ($i = 0; $i < self::MAX_MENU_BUTTONS; $i++) {
            $label = is_array($labels) ? trim((string) ($labels[$i] ?? '')) : '';
            if ($label === '') {
                continue;
            }
            $kind = is_array($kinds) ? (string) ($kinds[$i] ?? 'link') : 'link';
            if (!in_array($kind, ['link', 'reply'], true)) {
                $kind = 'link';
            }
            $replyMode = is_array($replyModes) ? (string) ($replyModes[$i] ?? 'text') : 'text';
            if (!in_array($replyMode, ['text', 'url', 'file'], true)) {
                $replyMode = 'text';
            }
            $out[] = [
                'id' => 'btn' . ($i + 1),
                'label' => $label,
                'kind' => $kind,
                'url' => is_array($urls) ? trim((string) ($urls[$i] ?? '')) : '',
                'reply_mode' => $replyMode,
                'reply_text' => is_array($replyTexts) ? (string) ($replyTexts[$i] ?? '') : '',
                'reply_url_caption' => is_array($replyUrlCaptions) ? (string) ($replyUrlCaptions[$i] ?? '') : '',
                'reply_url' => is_array($replyUrls) ? trim((string) ($replyUrls[$i] ?? '')) : '',
                'reply_file_token' => is_array($replyFileTokens) ? trim((string) ($replyFileTokens[$i] ?? '')) : '',
                'reply_file_caption' => is_array($replyFileCaptions) ? (string) ($replyFileCaptions[$i] ?? '') : '',
            ];
        }
        return self::normalizeMenuButtons($out);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function withMenuButtons(array $data): array
    {
        $buttons = $data['menu_buttons'] ?? null;
        if (is_array($buttons) && $buttons !== []) {
            $data['menu_buttons'] = self::normalizeMenuButtons($buttons);
            return $data;
        }
        $data['menu_buttons'] = self::legacyMenuButtons($data);
        return $data;
    }

    /**
     * @param array<string, mixed> $config
     * @return list<array<string, mixed>>
     */
    public static function resolveMenuButtons(array $config): array
    {
        $buttons = $config['menu_buttons'] ?? null;
        if (is_array($buttons) && $buttons !== []) {
            return self::normalizeMenuButtons($buttons);
        }
        return self::legacyMenuButtons($config);
    }

    /**
     * @return array<string, mixed>
     */
    public static function emptyMenuButton(int $index): array
    {
        return [
            'id' => 'btn' . ($index + 1),
            'label' => '',
            'kind' => 'link',
            'url' => '',
            'reply_mode' => 'text',
            'reply_text' => '',
            'reply_url_caption' => '',
            'reply_url' => '',
            'reply_file_token' => '',
            'reply_file_caption' => '',
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @return list<array<string, mixed>>
     */
    private static function legacyMenuButtons(array $data): array
    {
        $out = [];
        $catLabel = trim((string) ($data['catalog_button_text'] ?? ''));
        if ($catLabel !== '') {
            $mode = (string) ($data['catalog_mode'] ?? 'link');
            $out[] = [
                'id' => 'catalog',
                'label' => $catLabel,
                'kind' => 'reply',
                'url' => '',
                'reply_mode' => $mode === 'file' ? 'file' : 'url',
                'reply_text' => (string) ($data['catalog_text'] ?? ''),
                'reply_url_caption' => (string) ($data['catalog_link_text'] ?? 'Каталог PDF:'),
                'reply_url' => trim((string) ($data['catalog_pdf_url'] ?? '')),
                'reply_file_token' => trim((string) ($data['catalog_file_token'] ?? '')),
                'reply_file_caption' => (string) ($data['catalog_file_caption'] ?? 'Каталог во вложении:'),
            ];
        }
        $channelUrl = trim((string) ($data['channel_url'] ?? ''));
        $channelLabel = trim((string) ($data['channel_button_text'] ?? ''));
        if ($channelUrl !== '' && $channelLabel !== '') {
            $out[] = [
                'id' => 'btn_channel',
                'label' => $channelLabel,
                'kind' => 'link',
                'url' => $channelUrl,
                'reply_mode' => 'text',
                'reply_text' => '',
                'reply_url_caption' => '',
                'reply_url' => '',
                'reply_file_token' => '',
                'reply_file_caption' => '',
            ];
        }
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $buttons
     * @return list<array<string, mixed>>
     */
    private static function normalizeMenuButtons(array $buttons): array
    {
        $out = [];
        $n = 0;
        foreach ($buttons as $btn) {
            if (!is_array($btn)) {
                continue;
            }
            $label = trim((string) ($btn['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $kind = (string) ($btn['kind'] ?? 'link');
            if (!in_array($kind, ['link', 'reply'], true)) {
                $kind = 'link';
            }
            $replyMode = (string) ($btn['reply_mode'] ?? 'text');
            if (!in_array($replyMode, ['text', 'url', 'file'], true)) {
                $replyMode = 'text';
            }
            $id = trim((string) ($btn['id'] ?? ''));
            if ($id === '') {
                $n++;
                $id = 'btn' . $n;
            }
            $out[] = [
                'id' => $id,
                'label' => $label,
                'kind' => $kind,
                'url' => trim((string) ($btn['url'] ?? '')),
                'reply_mode' => $replyMode,
                'reply_text' => (string) ($btn['reply_text'] ?? ''),
                'reply_url_caption' => (string) ($btn['reply_url_caption'] ?? ''),
                'reply_url' => trim((string) ($btn['reply_url'] ?? '')),
                'reply_file_token' => trim((string) ($btn['reply_file_token'] ?? '')),
                'reply_file_caption' => (string) ($btn['reply_file_caption'] ?? ''),
            ];
            if (count($out) >= self::MAX_MENU_BUTTONS) {
                break;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function defaultsFromConfig(array $config): array
    {
        $examplePath = dirname(__DIR__) . '/data/funnel.example.json';
        if (is_readable($examplePath)) {
            $fromExample = self::loadRaw($examplePath);
            if ($fromExample !== []) {
                return self::withMenuButtons(self::normalize($fromExample));
            }
        }

        return self::withMenuButtons(self::normalize([
            'welcome_text' => 'Здравствуйте!',
            'start_contact_buttons' => ['Узнать цены', 'Выслать примеры работ'],
            'format' => 'markdown',
            'welcome_image_token' => '',
            'welcome_video_token' => '',
            'showroom_text' => '',
            'showroom_image_tokens' => [],
            'showroom_video_token' => '',
            'discount_percent' => 0,
            'discount_days' => 0,
            'discount_text' => '',
            'post_contact_menu_hint' => 'Выберите действие:',
            'showroom_enabled' => true,
            'menu_enabled' => true,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private static function loadRaw(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }
        try {
            /** @var array<string, mixed> $data */
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            return is_array($data) ? $data : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private static function normalize(array $data): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $out[$key] = $data[$key];
        }
        if (!isset($out['start_contact_buttons']) || !is_array($out['start_contact_buttons'])) {
            $out['start_contact_buttons'] = [];
        }
        if (!isset($out['showroom_image_tokens']) || !is_array($out['showroom_image_tokens'])) {
            $out['showroom_image_tokens'] = [];
        }
        $out['discount_percent'] = max(0, (int) ($out['discount_percent'] ?? 0));
        $out['discount_days'] = max(0, (int) ($out['discount_days'] ?? 0));
        $fmt = (string) ($out['format'] ?? 'markdown');
        $out['format'] = in_array($fmt, ['markdown', 'html'], true) ? $fmt : 'markdown';
        if (array_key_exists('showroom_enabled', $out)) {
            $out['showroom_enabled'] = !empty($out['showroom_enabled']);
        }
        if (array_key_exists('menu_enabled', $out)) {
            $out['menu_enabled'] = !empty($out['menu_enabled']);
        }
        if (isset($out['menu_buttons']) && is_array($out['menu_buttons'])) {
            $out['menu_buttons'] = self::normalizeMenuButtons($out['menu_buttons']);
        }
        return $out;
    }
}
