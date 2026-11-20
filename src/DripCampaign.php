<?php
declare(strict_types=1);

/**
 * Drip-рассылка по дням от contact_at (файл data/drip_campaign.json + data/users/).
 */
final class DripCampaign
{
    private string $campaignPath;
    private UserStore $users;
    /** @var array<string, mixed> */
    private array $config;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(string $projectRoot, UserStore $users, array $config)
    {
        $this->campaignPath = rtrim($projectRoot, '/\\') . '/data/drip_campaign.json';
        $this->users = $users;
        $this->config = $config;
    }

    /**
     * @return array{sent: int, errors: int}
     */
    public function runDue(MaxClient $api): array
    {
        $steps = $this->loadSteps();
        if ($steps === []) {
            return ['sent' => 0, 'errors' => 0];
        }
        $format = (string) ($this->config['format'] ?? 'markdown');
        $delayMs = max(0, (int) ($this->config['drip_send_delay_ms'] ?? 50));
        $sent = 0;
        $errors = 0;
        $now = time();

        foreach ($this->users->listWithContact() as $user) {
            $userId = (int) ($user['user_id'] ?? 0);
            $contactAt = (int) ($user['contact_at'] ?? 0);
            if ($userId === 0 || $contactAt === 0) {
                continue;
            }
            if (!empty($user['drip_dialog_blocked'])) {
                continue;
            }
            /** @var list<string> $done */
            $done = is_array($user['drip_sent'] ?? null) ? $user['drip_sent'] : [];

            foreach ($steps as $step) {
                if (empty($step['enabled'])) {
                    continue;
                }
                $stepId = (string) ($step['id'] ?? '');
                if ($stepId === '' || in_array($stepId, $done, true)) {
                    continue;
                }
                $afterDays = max(0, (int) ($step['after_days'] ?? 0));
                $dueAt = $contactAt + $afterDays * 86400;
                if ($now < $dueAt) {
                    continue;
                }

                try {
                    $this->sendStep($api, $userId, $step, $format);
                    $this->users->markDripSent($userId, $stepId);
                    $sent++;
                    $this->log('drip sent user=' . $userId . ' step=' . $stepId);
                } catch (Throwable $e) {
                    $errors++;
                    if (self::isDialogSuspendedError($e)) {
                        $alreadyBlocked = !empty($user['drip_dialog_blocked']);
                        $this->users->markDripDialogBlocked($userId);
                        if (!$alreadyBlocked) {
                            $this->log(
                                'drip blocked user=' . $userId . ' step=' . $stepId . ': dialog.suspended, дальнейшие шаги пропускаются'
                            );
                        }
                        break;
                    }
                    $this->log('drip error user=' . $userId . ' step=' . $stepId . ': ' . $e->getMessage());
                }
                if ($delayMs > 0) {
                    usleep($delayMs * 1000);
                }
            }
        }

        return ['sent' => $sent, 'errors' => $errors];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function loadSteps(): array
    {
        if (!is_readable($this->campaignPath)) {
            return [];
        }
        $raw = @file_get_contents($this->campaignPath);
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
        if (!is_array($steps)) {
            return [];
        }
        $out = [];
        foreach ($steps as $step) {
            if (is_array($step)) {
                $out[] = $step;
            }
        }
        usort($out, static function (array $a, array $b): int {
            return ((int) ($a['after_days'] ?? 0)) <=> ((int) ($b['after_days'] ?? 0));
        });
        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findStepById(string $stepId): ?array
    {
        if ($stepId === '') {
            return null;
        }
        foreach ($this->loadSteps() as $step) {
            if ((string) ($step['id'] ?? '') === $stepId) {
                return $step;
            }
        }
        return null;
    }

    /**
     * Режим тестирования: все шаги цепочки сразу, без enabled / after_days / drip_sent.
     */
    public function sendAllStepsToUser(MaxClient $api, int $userId): void
    {
        $steps = $this->loadSteps();
        if ($steps === []) {
            return;
        }
        $format = (string) ($this->config['format'] ?? 'markdown');
        $delayMs = max(0, (int) ($this->config['drip_send_delay_ms'] ?? 50));
        foreach ($steps as $step) {
            try {
                $this->sendStep($api, $userId, $step, $format);
            } catch (Throwable $e) {
                $this->log('[test] drip user=' . $userId . ' step=' . ($step['id'] ?? '?') . ': ' . $e->getMessage());
            }
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }
    }

    /**
     * @param array<string, mixed> $step
     */
    private function sendStep(MaxClient $api, int $userId, array $step, string $format): void
    {
        $text = (string) ($step['text'] ?? '');
        $imageTokens = $step['image_tokens'] ?? [];
        if (!is_array($imageTokens)) {
            $imageTokens = [];
        }
        $videoToken = (string) ($step['video_token'] ?? '');
        $fileToken = (string) ($step['file_token'] ?? '');
        $linkButtons = $step['link_buttons'] ?? [];
        if (!is_array($linkButtons)) {
            $linkButtons = [];
        }
        $actionButtons = $step['action_buttons'] ?? [];
        if (!is_array($actionButtons)) {
            $actionButtons = [];
        }
        $stepId = (string) ($step['id'] ?? '');
        $rows = array_merge(
            MessageBuilder::linkButtonsToRows($linkButtons),
            MessageBuilder::actionButtonsToRows($actionButtons, $stepId)
        );

        $bodies = MessageBuilder::buildBodiesWithMedia(
            $text,
            $format,
            array_map('strval', $imageTokens),
            $videoToken,
            $fileToken,
            $rows
        );
        if ($bodies === [] && $text !== '') {
            $bodies = [MessageBuilder::text($text, $format, $rows !== [] ? [MessageBuilder::inlineKeyboard($rows)] : [])];
        }
        foreach ($bodies as $body) {
            if (($body['text'] ?? '') === '' && empty($body['attachments'])) {
                continue;
            }
            $api->sendMessageToUser($userId, $body);
        }
    }

    private static function isDialogSuspendedError(Throwable $e): bool
    {
        return str_contains($e->getMessage(), 'error.dialog.suspended')
            || str_contains($e->getMessage(), 'dialog.suspended');
    }

    private function log(string $message): void
    {
        $log = (string) ($this->config['logfile'] ?? '');
        if ($log === '') {
            return;
        }
        require_once __DIR__ . '/BotLog.php';
        BotLog::append($log, date('c') . ' [drip] ' . $message . "\n", BotLog::maxBytesFromConfig($this->config));
    }
}
