<?php
declare(strict_types=1);

/**
 * Хранение шагов drip в MySQL (глобальная цепочка и override по дилеру).
 */
final class DripCampaignRepository
{
  public const GLOBAL_DEALER_ID = 0;

  public static function tableReady(PDO $pdo): bool
  {
    try {
      $pdo->query('SELECT 1 FROM drip_campaigns LIMIT 1');

      return true;
    } catch (Throwable $e) {
      return false;
    }
  }

  /**
   * @return list<array<string, mixed>>
   */
  public static function loadSteps(PDO $pdo, int $dealerId): array
  {
    if (!self::tableReady($pdo)) {
      return [];
    }
    $stmt = $pdo->prepare('SELECT steps_json FROM drip_campaigns WHERE dealer_id = :did LIMIT 1');
    $stmt->execute(['did' => max(0, $dealerId)]);
    $row = $stmt->fetch();
    if ($row === false) {
      return [];
    }

    return self::decodeSteps($row['steps_json'] ?? null);
  }

  /**
   * Для админки: своя цепочка дилера или глобальная как шаблон.
   *
   * @return list<array<string, mixed>>
   */
  public static function loadStepsForEdit(PDO $pdo, int $dealerId, string $projectRoot): array
  {
    $own = self::loadSteps($pdo, $dealerId);
    if ($own !== []) {
      return $own;
    }

    return self::loadGlobalSteps($pdo, $projectRoot);
  }

  public static function hasDealerOverride(PDO $pdo, int $dealerId): bool
  {
    if ($dealerId <= 0 || !self::tableReady($pdo)) {
      return false;
    }
    $stmt = $pdo->prepare('SELECT 1 FROM drip_campaigns WHERE dealer_id = :did LIMIT 1');
    $stmt->execute(['did' => $dealerId]);

    return $stmt->fetch() !== false;
  }

  /**
   * @return list<array<string, mixed>>
   */
  public static function loadGlobalSteps(PDO $pdo, string $projectRoot): array
  {
    $steps = self::loadSteps($pdo, self::GLOBAL_DEALER_ID);
    if ($steps !== []) {
      return $steps;
    }
    self::importGlobalFromFileIfEmpty($pdo, self::defaultFilePath($projectRoot));

    return self::loadSteps($pdo, self::GLOBAL_DEALER_ID);
  }

  /**
   * @param list<array<string, mixed>> $steps
   */
  public static function saveSteps(PDO $pdo, int $dealerId, array $steps): void
  {
    if (!self::tableReady($pdo)) {
      throw new RuntimeException('Таблица drip_campaigns не найдена. Установите схему БД.');
    }
    $dealerId = max(0, $dealerId);
    $normalized = self::normalizeSteps($steps);
    $json = json_encode($normalized, JSON_UNESCAPED_UNICODE);
    if ($json === false) {
      throw new RuntimeException('json_encode drip steps failed');
    }
    $now = time();
    $stmt = $pdo->prepare(
      'INSERT INTO drip_campaigns (dealer_id, steps_json, updated_at)
       VALUES (:did, :json, :t)
       ON DUPLICATE KEY UPDATE steps_json = VALUES(steps_json), updated_at = VALUES(updated_at)'
    );
    $stmt->execute([
      'did' => $dealerId,
      'json' => $json,
      't' => $now,
    ]);
  }

  public static function importGlobalFromFileIfEmpty(PDO $pdo, string $filePath): void
  {
    if (!self::tableReady($pdo)) {
      return;
    }
    if (self::loadSteps($pdo, self::GLOBAL_DEALER_ID) !== []) {
      return;
    }
    $fromFile = self::loadStepsFromFile($filePath);
    if ($fromFile === []) {
      return;
    }
    self::saveSteps($pdo, self::GLOBAL_DEALER_ID, $fromFile);
  }

  /**
   * @return list<array<string, mixed>>
   */
  public static function loadStepsFromFile(string $path): array
  {
    if (!is_readable($path)) {
      return [];
    }
    $raw = @file_get_contents($path);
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

    return self::normalizeSteps($out);
  }

  public static function defaultFilePath(string $projectRoot): string
  {
    return rtrim($projectRoot, '/\\') . '/data/drip_campaign.json';
  }

  /**
   * @param mixed $raw
   * @return list<array<string, mixed>>
   */
  private static function decodeSteps(mixed $raw): array
  {
    if (is_string($raw)) {
      try {
        /** @var mixed $decoded */
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
      } catch (Throwable $e) {
        return [];
      }
      if (!is_array($decoded)) {
        return [];
      }

      return self::normalizeSteps($decoded);
    }
    if (is_array($raw)) {
      return self::normalizeSteps($raw);
    }

    return [];
  }

  /**
   * @param list<array<string, mixed>> $steps
   * @return list<array<string, mixed>>
   */
  public static function normalizeSteps(array $steps): array
  {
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
}