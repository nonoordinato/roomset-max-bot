<?php
declare(strict_types=1);

/**
 * Сборка тел сообщений MAX (текст, вложения, клавиатура).
 */
final class MessageBuilder
{
    /**
     * @param list<array<string, mixed>> $extraAttachments
     * @return array<string, mixed>
     */
    public static function text(
        string $text,
        string $format = 'markdown',
        array $extraAttachments = []
    ): array {
        $body = [
            'text' => $text,
            'format' => $format,
        ];
        if ($extraAttachments !== []) {
            $body['attachments'] = $extraAttachments;
        }
        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    public static function inlineKeyboard(array $rows): array
    {
        return [
            'type' => 'inline_keyboard',
            'payload' => ['buttons' => $rows],
        ];
    }

    /**
     * Token для вложения image: строка или JSON с photos/token (legacy из админки).
     */
    public static function extractImageToken(string $code): ?string
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        if ($code[0] === '{') {
            try {
                /** @var mixed $data */
                $data = json_decode($code, true, 512, JSON_THROW_ON_ERROR);
                if (is_array($data)) {
                    if (isset($data['photos']) && is_array($data['photos'])) {
                        return self::firstTokenFromPhotos($data['photos']);
                    }
                    if (isset($data['token']) && is_string($data['token'])) {
                        $t = trim($data['token']);
                        return $t !== '' ? $t : null;
                    }
                }
            } catch (Throwable $e) {
                return null;
            }
            return null;
        }
        return $code;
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
     * @return array<string, mixed>|null
     */
    public static function imageAttachmentFromCode(string $code): ?array
    {
        $token = self::extractImageToken($code);
        if ($token === null || $token === '') {
            return null;
        }
        return ['type' => 'image', 'payload' => ['token' => $token]];
    }

    /**
     * Одно сообщение: текст + все вложения (фото, видео, файл, клавиатура).
     *
     * @param list<string> $imageTokens
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function buildBodiesWithMedia(
        string $text,
        string $format,
        array $imageTokens,
        string $videoToken,
        string $fileToken,
        array $rows = []
    ): array {
        $attachments = [];

        foreach ($imageTokens as $token) {
            $image = self::imageAttachmentFromCode($token);
            if ($image !== null) {
                $attachments[] = $image;
            }
        }

        $vt = trim($videoToken);
        if ($vt !== '') {
            $attachments[] = ['type' => 'video', 'payload' => ['token' => $vt]];
        }

        $ft = trim($fileToken);
        if ($ft !== '') {
            $attachments[] = ['type' => 'file', 'payload' => ['token' => $ft]];
        }

        if ($rows !== []) {
            $attachments[] = self::inlineKeyboard($rows);
        }

        if ($text === '' && $attachments === []) {
            return [];
        }

        return [self::text($text, $format, $attachments)];
    }

    public static function substitutePlaceholders(string $text, array $vars): string
    {
        $out = $text;
        foreach ($vars as $key => $value) {
            $out = str_replace('{' . $key . '}', (string) $value, $out);
        }
        return $out;
    }

    /**
     * Строки «Подпись|https://…» для кнопок-ссылок в рассылке.
     *
     * @return list<array{text: string, url: string}>
     */
    public static function parseLinkButtonLines(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode('|', $line, 2);
            $text = trim($parts[0] ?? '');
            $url = trim($parts[1] ?? '');
            if ($text !== '' && $url !== '') {
                $out[] = ['text' => $text, 'url' => $url];
            }
        }
        return $out;
    }

    /**
     * @param list<array{text: string, url: string}> $buttons
     * @return list<list<array<string, mixed>>>
     */
    public static function linkButtonsToRows(array $buttons): array
    {
        $rows = [];
        foreach ($buttons as $btn) {
            $text = trim((string) ($btn['text'] ?? ''));
            $url = trim((string) ($btn['url'] ?? ''));
            if ($text === '' || $url === '') {
                continue;
            }
            $rows[] = [[
                'type' => 'link',
                'text' => $text,
                'url' => $url,
            ]];
        }
        return $rows;
    }

    public static function dripActionPayload(string $stepId, int $index): string
    {
        return 'drip|' . $stepId . '|' . $index;
    }

    /**
     * @return array{step_id: string, index: int}|null
     */
    public static function parseDripActionPayload(string $payload): ?array
    {
        if (!str_starts_with($payload, 'drip|')) {
            return null;
        }
        $parts = explode('|', $payload, 3);
        if (count($parts) !== 3) {
            return null;
        }
        $stepId = $parts[1];
        if ($stepId === '' || !ctype_digit($parts[2])) {
            return null;
        }
        return ['step_id' => $stepId, 'index' => (int) $parts[2]];
    }

    /**
     * CTA в рассылке: Подпись|Метка для менеджеров|Ответ клиенту (3-я часть необязательна).
     *
     * @return list<array{text: string, notify: string, reply: string}>
     */
    public static function parseActionButtonLines(string $raw): array
    {
        $raw = trim($raw);
        if ($raw === '') {
            return [];
        }
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = array_map('trim', explode('|', $line));
            $text = $parts[0] ?? '';
            $notify = $parts[1] ?? '';
            $reply = $parts[2] ?? '';
            if ($text === '') {
                continue;
            }
            if ($notify === '') {
                $notify = $text;
            }
            $out[] = ['text' => $text, 'notify' => $notify, 'reply' => $reply];
        }
        return $out;
    }

    /**
     * @param list<array{text: string, notify: string, reply: string}> $buttons
     */
    public static function formatActionButtonLines(array $buttons): string
    {
        $lines = [];
        foreach ($buttons as $btn) {
            $text = trim((string) ($btn['text'] ?? ''));
            $notify = trim((string) ($btn['notify'] ?? ''));
            $reply = trim((string) ($btn['reply'] ?? ''));
            if ($text === '') {
                continue;
            }
            $line = $text . '|' . ($notify !== '' ? $notify : $text);
            if ($reply !== '') {
                $line .= '|' . $reply;
            }
            $lines[] = $line;
        }
        return implode("\n", $lines);
    }

    /**
     * @param list<array{text: string, notify: string, reply: string}> $buttons
     * @return list<list<array<string, mixed>>>
     */
    public static function actionButtonsToRows(array $buttons, string $stepId): array
    {
        if ($stepId === '') {
            return [];
        }
        $rows = [];
        foreach ($buttons as $i => $btn) {
            $text = trim((string) ($btn['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $rows[] = [[
                'type' => 'callback',
                'text' => $text,
                'payload' => self::dripActionPayload($stepId, $i),
            ]];
        }
        return $rows;
    }
}
