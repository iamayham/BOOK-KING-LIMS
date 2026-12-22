<?php
// Admin passwords: new and changed passwords are stored as hashes. Older admin
// rows that still hold a plain password keep working and are upgraded to a hash
// the next time that admin signs in.

if (!function_exists('bk_admin_password_is_hash')) {
    function bk_admin_password_is_hash(string $stored): bool
    {
        $info = password_get_info($stored);
        return !empty($info['algo']);
    }

    function bk_admin_password_matches(string $plain, string $stored): bool
    {
        if ($stored === '') {
            return false;
        }
        if (bk_admin_password_is_hash($stored)) {
            return password_verify($plain, $stored);
        }
        return hash_equals($stored, $plain);
    }

    // True when admin.password is wide enough for a hash (60+ characters).
    // If it isn't, the old plain storage is kept so no admin gets locked out.
    function bk_admin_password_column_fits_hash(PDO $pdo): bool
    {
        static $fits = null;
        if ($fits !== null) {
            return $fits;
        }
        try {
            $stmt = $pdo->query(
                "SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin' AND COLUMN_NAME = 'password'"
            );
            $length = $stmt ? $stmt->fetchColumn() : false;
            $fits = $length === null || ($length !== false && (int) $length >= 255);
        } catch (Throwable $e) {
            $fits = false;
        }
        if (!$fits) {
            error_log('[security] admin.password column is too short for hashes; widen it to VARCHAR(255).');
        }
        return $fits;
    }

    // The value to store for a new or changed admin password.
    function bk_admin_password_for_storage(PDO $pdo, string $plain): string
    {
        return bk_admin_password_column_fits_hash($pdo) ? password_hash($plain, PASSWORD_DEFAULT) : $plain;
    }
}
