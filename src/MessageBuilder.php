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
}
