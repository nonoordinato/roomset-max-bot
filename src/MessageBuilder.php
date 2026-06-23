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
        $bodies = [];
        $keyboard = $rows !== [] ? [self::inlineKeyboard($rows)] : [];

        $firstAttachments = $keyboard;
        foreach ($imageTokens as $token) {
            $t = trim($token);
            if ($t === '') {
                continue;
            }
            $firstAttachments[] = ['type' => 'image', 'payload' => ['token' => $t]];
            break;
        }

        $bodies[] = self::text($text, $format, $firstAttachments);

        $extraImages = 0;
        foreach ($imageTokens as $i => $token) {
            $t = trim($token);
            if ($t === '' || $i === 0) {
                continue;
            }
            $extraImages++;
            $atts = [['type' => 'image', 'payload' => ['token' => $t]]];
            if ($extraImages === 1 && $keyboard !== [] && count($bodies) === 1) {
                // клавиатура уже на первом сообщении
            }
            $bodies[] = self::text('', $format, $atts);
        }

        $vt = trim($videoToken);
        if ($vt !== '') {
            $bodies[] = self::text('', $format, [
                ['type' => 'video', 'payload' => ['token' => $vt]],
            ]);
        }

        $ft = trim($fileToken);
        if ($ft !== '') {
            $bodies[] = self::text('', $format, [
                ['type' => 'file', 'payload' => ['token' => $ft]],
            ]);
        }

        return $bodies;
    }
}
