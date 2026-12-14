<?php
declare(strict_types=1);

require_once __DIR__ . '/ProfileStore.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/DripCampaignRepository.php';

/**
 * Drip-рассылка по дням от contact_at (MySQL drip_campaigns или data/drip_campaign.json).
 */
final class DripCampaign
{
    private string $campaignPath;
    private ProfileStore $users;
    /** @var array<string, mixed> */
    private array $config;
    private ?PDO $pdo;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(string $projectRoot, ProfileStore $users, array $config)
    {
        $this->campaignPath = DripCampaignRepository::defaultFilePath($projectRoot);
        $this->users = $users;
        $this->config = $config;
        $this->pdo = Database::connect($config);
        if ($this->pdo !== null && Database::schemaReady($this->pdo)) {
            Database::ensureDripCampaignsSchema($this->pdo, $projectRoot);
        }
    }

    /**
     * @return array{sent: int, errors: int}
     */
    public function runDue(MaxClient $api): array
    {
        $format = (string) ($this->config['format'] ?? 'markdown');
        $delayMs = max(0, (int) ($this->config['drip_send_delay_ms'] ?? 50));
        $sent = 0;
        $errors = 0;
        $now = time();
        /** @var array<int, list<array<string, mixed>>> $stepsByDealer */
        $stepsByDealer = [];

        foreach ($this->users->listWithContact() as $user) {
            $userId = (int) ($user['user_id'] ?? 0);
            $contactAt = (int) ($user['contact_at'] ?? 0);
            if ($userId === 0 || $contactAt === 0) {
                continue;
            }
            if (!empty($user['drip_dialog_blocked'])) {
                continue;
            }
            $dealerId = max(0, (int) ($user['dealer_id'] ?? 0));
            if (!isset($stepsByDealer[$dealerId])) {
                $stepsByDealer[$dealerId] = $this->loadStepsForDealer($dealerId);
            }
            $steps = $stepsByDealer[$dealerId];
            if ($steps === []) {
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
                    $this->log('drip sent user=' . $userId . ' dealer=' . $dealerId . ' step=' . $stepId);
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
        return $this->loadStepsForDealer(0);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function loadStepsForDealer(int $dealerId): array
    {
        $dealerId = max(0, $dealerId);
        if ($dealerId > 0) {
            require_once __DIR__ . '/DealerService.php';
            $dealers = DealerService::fromConfig($this->config);
            if ($dealers->isNetworkOwnerDealerId($dealerId)) {
                $dealerId = 0;
            }
        }
        if ($this->pdo !== null && DripCampaignRepository::tableReady($this->pdo)) {
            if ($dealerId > 0) {
                $own = DripCampaignRepository::loadSteps($this->pdo, $dealerId);
                if ($own !== []) {
                    return $own;
                }
            }

            return DripCampaignRepository::loadGlobalSteps($this->pdo, dirname($this->campaignPath, 2));
        }

        return DripCampaignRepository::loadStepsFromFile($this->campaignPath);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findStepById(string $stepId, int $dealerId = 0): ?array
    {
        if ($stepId === '') {
            return null;
        }
        foreach ($this->loadStepsForDealer($dealerId) as $step) {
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
        $dealerId = $this->users->getDealerId($userId);
        $steps = $this->loadStepsForDealer($dealerId);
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