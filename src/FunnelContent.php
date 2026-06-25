<?php
declare(strict_types=1);

/**
 * Тексты и медиа воронки бота — data/funnel.json (редактируется в админке).
 * Секреты и техника остаются в config.php; при отсутствии ключа в JSON — fallback из config.
 */
final class FunnelContent
{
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
        'catalog_button_text',
        'catalog_mode',
        'catalog_pdf_url',
        'catalog_link_text',
        'catalog_file_token',
        'catalog_file_caption',
        'catalog_text',
        'channel_url',
        'channel_button_text',
        'showroom_enabled',
        'menu_enabled',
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
        return $config;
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
        return array_merge($defaults, $raw);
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

        $mode = (string) ($post['catalog_mode'] ?? 'link');
        if (!in_array($mode, ['link', 'file'], true)) {
            $mode = 'link';
        }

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
            'catalog_button_text' => trim((string) ($post['catalog_button_text'] ?? '')),
            'catalog_mode' => $mode,
            'catalog_pdf_url' => trim((string) ($post['catalog_pdf_url'] ?? '')),
            'catalog_link_text' => (string) ($post['catalog_link_text'] ?? ''),
            'catalog_file_token' => trim((string) ($post['catalog_file_token'] ?? '')),
            'catalog_file_caption' => (string) ($post['catalog_file_caption'] ?? ''),
            'catalog_text' => (string) ($post['catalog_text'] ?? ''),
            'channel_url' => trim((string) ($post['channel_url'] ?? '')),
            'channel_button_text' => trim((string) ($post['channel_button_text'] ?? '')),
            'showroom_enabled' => !empty($post['showroom_enabled']),
            'menu_enabled' => !empty($post['menu_enabled']),
        ]);
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public static function defaultsFromConfig(array $config): array
    {
        $buttons = $config['start_contact_buttons'] ?? null;
        if (!is_array($buttons) || $buttons === []) {
            $buttons = $config['contact_buttons'] ?? ['Узнать цены', 'Выслать примеры работ'];
        }
        if (!is_array($buttons)) {
            $buttons = [];
        }

        $images = $config['showroom_image_tokens'] ?? [];
        if (!is_array($images)) {
            $images = [];
        }

        return self::normalize([
            'welcome_text' => (string) ($config['welcome_text'] ?? 'Здравствуйте!'),
            'start_contact_buttons' => array_values(array_map('strval', $buttons)),
            'format' => (string) ($config['format'] ?? 'markdown'),
            'welcome_image_token' => (string) ($config['welcome_image_token'] ?? ''),
            'welcome_video_token' => (string) ($config['welcome_video_token'] ?? ''),
            'showroom_text' => (string) ($config['showroom_text'] ?? ''),
            'showroom_image_tokens' => array_values(array_map('strval', $images)),
            'showroom_video_token' => (string) ($config['showroom_video_token'] ?? ''),
            'discount_percent' => (int) ($config['discount_percent'] ?? 0),
            'discount_days' => (int) ($config['discount_days'] ?? 0),
            'discount_text' => (string) ($config['discount_text'] ?? ''),
            'post_contact_menu_hint' => (string) ($config['post_contact_menu_hint'] ?? 'Выберите действие:'),
            'catalog_button_text' => (string) ($config['catalog_button_text'] ?? 'Получить каталог'),
            'catalog_mode' => (string) ($config['catalog_mode'] ?? 'link'),
            'catalog_pdf_url' => (string) ($config['catalog_pdf_url'] ?? ''),
            'catalog_link_text' => (string) ($config['catalog_link_text'] ?? 'Каталог PDF:'),
            'catalog_file_token' => (string) ($config['catalog_file_token'] ?? ''),
            'catalog_file_caption' => (string) ($config['catalog_file_caption'] ?? 'Каталог во вложении:'),
            'catalog_text' => (string) ($config['catalog_text'] ?? ''),
            'channel_url' => (string) ($config['channel_url'] ?? ''),
            'channel_button_text' => (string) ($config['channel_button_text'] ?? 'Официальный канал'),
            'showroom_enabled' => !array_key_exists('showroom_enabled', $config) || !empty($config['showroom_enabled']),
            'menu_enabled' => !array_key_exists('menu_enabled', $config) || !empty($config['menu_enabled']),
        ]);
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
        $mode = (string) ($out['catalog_mode'] ?? 'link');
        $out['catalog_mode'] = in_array($mode, ['link', 'file'], true) ? $mode : 'link';
        $fmt = (string) ($out['format'] ?? 'markdown');
        $out['format'] = in_array($fmt, ['markdown', 'html'], true) ? $fmt : 'markdown';
        if (array_key_exists('showroom_enabled', $out)) {
            $out['showroom_enabled'] = !empty($out['showroom_enabled']);
        }
        if (array_key_exists('menu_enabled', $out)) {
            $out['menu_enabled'] = !empty($out['menu_enabled']);
        }
        return $out;
    }
}
