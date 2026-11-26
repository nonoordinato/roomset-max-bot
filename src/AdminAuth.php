<?php
declare(strict_types=1);

/**
 * Вход в админку: логин + пароль, сессия PHP.
 */
final class AdminAuth
{
    private const SESSION_KEY = 'max_bot_admin_user';

    /**
     * @return array{id: int, login: string, role: string, dealer_id: int|null}|null
     */
    public static function current(): ?array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return null;
        }
        $u = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($u) || empty($u['id'])) {
            return null;
        }

        return [
            'id' => (int) $u['id'],
            'login' => (string) ($u['login'] ?? ''),
            'role' => (string) ($u['role'] ?? 'owner'),
            'dealer_id' => isset($u['dealer_id']) ? (int) $u['dealer_id'] : null,
        ];
    }

    public static function isLoggedIn(): bool
    {
        return self::current() !== null;
    }

    public static function isOwner(): bool
    {
        $u = self::current();

        return $u !== null && ($u['role'] ?? '') === 'owner';
    }

    public static function logout(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[self::SESSION_KEY]);
        }
    }

    public static function hashPassword(string $password): string
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new RuntimeException('password_hash failed');
        }

        return $hash;
    }

    public static function attempt(PDO $pdo, string $login, string $password): bool
    {
        $login = trim($login);
        if ($login === '' || $password === '') {
            return false;
        }
        $stmt = $pdo->prepare(
            'SELECT id, login, password_hash, role, dealer_id FROM admin_accounts
             WHERE login = :login AND is_active = 1 LIMIT 1'
        );
        $stmt->execute(['login' => $login]);
        $row = $stmt->fetch();
        if ($row === false) {
            return false;
        }
        if (!password_verify($password, (string) $row['password_hash'])) {
            return false;
        }
        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = self::hashPassword($password);
            $upd = $pdo->prepare('UPDATE admin_accounts SET password_hash = :h, updated_at = :t WHERE id = :id');
            $upd->execute(['h' => $newHash, 't' => time(), 'id' => (int) $row['id']]);
        }
        $now = time();
        $pdo->prepare('UPDATE admin_accounts SET last_login_at = :t WHERE id = :id')
            ->execute(['t' => $now, 'id' => (int) $row['id']]);

        $_SESSION[self::SESSION_KEY] = [
            'id' => (int) $row['id'],
            'login' => (string) $row['login'],
            'role' => (string) $row['role'],
            'dealer_id' => isset($row['dealer_id']) ? (int) $row['dealer_id'] : null,
        ];

        return true;
    }

    public static function tableReady(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT 1 FROM admin_accounts LIMIT 1');

            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function countAccounts(PDO $pdo): int
    {
        if (!self::tableReady($pdo)) {
            return 0;
        }

        return (int) $pdo->query('SELECT COUNT(*) FROM admin_accounts')->fetchColumn();
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function ensureOwner(PDO $pdo, array $config): void
    {
        if (!self::tableReady($pdo)) {
            return;
        }
        if (self::countAccounts($pdo) > 0) {
            return;
        }
        $login = trim((string) ($config['admin_login'] ?? 'admin'));
        $pass = (string) ($config['admin_password'] ?? $config['admin_secret'] ?? '');
        if ($login === '' || $pass === '') {
            throw new RuntimeException(
                'Нет admin_accounts. Задайте admin_login и admin_password (или admin_secret) в config.php и повторите импорт.'
            );
        }
        $now = time();
        $stmt = $pdo->prepare(
            'INSERT INTO admin_accounts (login, password_hash, role, dealer_id, is_active, created_at, updated_at)
             VALUES (:login, :hash, :role, NULL, 1, :c, :u)'
        );
        $stmt->execute([
            'login' => $login,
            'hash' => self::hashPassword($pass),
            'role' => 'owner',
            'c' => $now,
            'u' => $now,
        ]);
    }

    public static function changePassword(PDO $pdo, int $accountId, string $newPassword): void
    {
        $newPassword = trim($newPassword);
        if ($newPassword === '') {
            throw new InvalidArgumentException('Пустой пароль');
        }
        $stmt = $pdo->prepare(
            'UPDATE admin_accounts SET password_hash = :h, updated_at = :t WHERE id = :id'
        );
        $stmt->execute([
            'h' => self::hashPassword($newPassword),
            't' => time(),
            'id' => $accountId,
        ]);
    }

    public static function verifyCurrentPassword(PDO $pdo, int $accountId, string $password): bool
    {
        if ($password === '') {
            return false;
        }
        $stmt = $pdo->prepare('SELECT password_hash FROM admin_accounts WHERE id = :id AND is_active = 1 LIMIT 1');
        $stmt->execute(['id' => $accountId]);
        $hash = $stmt->fetchColumn();
        if ($hash === false || !is_string($hash)) {
            return false;
        }

        return password_verify($password, $hash);
    }

    /**
     * @return array{id: int, login: string, role: string, dealer_id: int|null}|null
     */
    public static function findDealerAccount(PDO $pdo, int $dealerId): ?array
    {
        if ($dealerId <= 0) {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT id, login, role, dealer_id FROM admin_accounts
             WHERE dealer_id = :did AND role = :role AND is_active = 1 LIMIT 1'
        );
        $stmt->execute(['did' => $dealerId, 'role' => 'dealer']);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'login' => (string) $row['login'],
            'role' => (string) $row['role'],
            'dealer_id' => isset($row['dealer_id']) ? (int) $row['dealer_id'] : null,
        ];
    }

    public static function suggestDealerLogin(PDO $pdo, string $name, int $exceptAccountId = 0): string
    {
        require_once __DIR__ . '/DealerService.php';
        $base = DealerService::loginFromName($name);
        $candidate = $base;
        $n = 2;
        while (self::loginTaken($pdo, $candidate, $exceptAccountId)) {
            $suffix = (string) $n;
            $maxBase = max(1, 64 - strlen($suffix));
            $candidate = substr($base, 0, $maxBase) . $suffix;
            $n++;
            if ($n > 9999) {
                throw new RuntimeException('Не удалось подобрать свободный логин');
            }
        }

        return $candidate;
    }

    public static function upsertDealerAccount(
        PDO $pdo,
        int $dealerId,
        string $login,
        ?string $newPassword
    ): void {
        if ($dealerId <= 0) {
            throw new InvalidArgumentException('Не указан дилер');
        }
        $login = strtolower(trim($login));
        if ($login === '') {
            return;
        }
        if (strlen($login) > 64) {
            throw new InvalidArgumentException('Логин не длиннее 64 символов.');
        }
        if (!preg_match('/^[a-z0-9]{3,64}$/', $login)) {
            throw new InvalidArgumentException(
                'Логин: только латиница и цифры, от 3 символов, без пробелов и знаков.'
            );
        }
        $existing = self::findDealerAccount($pdo, $dealerId);
        $accountId = $existing !== null ? (int) $existing['id'] : 0;
        if (self::loginTaken($pdo, $login, $accountId)) {
            throw new InvalidArgumentException('Логин «' . $login . '» уже занят. Сгенерируйте другой.');
        }
        $now = time();
        if ($existing === null) {
            $pass = $newPassword !== null ? trim($newPassword) : '';
            if ($pass === '') {
                throw new InvalidArgumentException('Для новой учётки дилера задайте или сгенерируйте пароль.');
            }
            $stmt = $pdo->prepare(
                'INSERT INTO admin_accounts (login, password_hash, role, dealer_id, is_active, created_at, updated_at)
                 VALUES (:login, :hash, :role, :did, 1, :c, :u)'
            );
            $stmt->execute([
                'login' => $login,
                'hash' => self::hashPassword($pass),
                'role' => 'dealer',
                'did' => $dealerId,
                'c' => $now,
                'u' => $now,
            ]);

            return;
        }
        if ($newPassword !== null && trim($newPassword) !== '') {
            $stmt = $pdo->prepare(
                'UPDATE admin_accounts SET login = :login, password_hash = :h, updated_at = :t WHERE id = :id'
            );
            $stmt->execute([
                'login' => $login,
                'h' => self::hashPassword(trim($newPassword)),
                't' => $now,
                'id' => $accountId,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE admin_accounts SET login = :login, updated_at = :t WHERE id = :id'
            );
            $stmt->execute(['login' => $login, 't' => $now, 'id' => $accountId]);
        }
    }

    public static function loginTaken(PDO $pdo, string $login, int $exceptAccountId = 0): bool
    {
        $login = trim($login);
        if ($login === '') {
            return true;
        }
        $sql = 'SELECT id FROM admin_accounts WHERE login = :login';
        $params = ['login' => $login];
        if ($exceptAccountId > 0) {
            $sql .= ' AND id != :id';
            $params['id'] = $exceptAccountId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetch() !== false;
    }

    /**
     * Обновляет логин и/или пароль своей учётки после проверки текущего пароля.
     */
    public static function updateOwnAccount(
        PDO $pdo,
        int $accountId,
        string $currentPassword,
        string $newLogin,
        ?string $newPassword
    ): void {
        if (!self::verifyCurrentPassword($pdo, $accountId, $currentPassword)) {
            throw new InvalidArgumentException('Текущий пароль неверен.');
        }
        $newLogin = trim($newLogin);
        if ($newLogin === '') {
            throw new InvalidArgumentException('Укажите логин.');
        }
        if (strlen($newLogin) > 64) {
            throw new InvalidArgumentException('Логин не длиннее 64 символов.');
        }
        if (self::loginTaken($pdo, $newLogin, $accountId)) {
            throw new InvalidArgumentException('Такой логин уже занят.');
        }
        $now = time();
        if ($newPassword !== null && $newPassword !== '') {
            $newPassword = trim($newPassword);
            if ($newPassword === '') {
                throw new InvalidArgumentException('Новый пароль не может быть пустым.');
            }
            $stmt = $pdo->prepare(
                'UPDATE admin_accounts SET login = :login, password_hash = :h, updated_at = :t WHERE id = :id'
            );
            $stmt->execute([
                'login' => $newLogin,
                'h' => self::hashPassword($newPassword),
                't' => $now,
                'id' => $accountId,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE admin_accounts SET login = :login, updated_at = :t WHERE id = :id'
            );
            $stmt->execute(['login' => $newLogin, 't' => $now, 'id' => $accountId]);
        }
        if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY]['login'] = $newLogin;
        }
    }
}