<?php
// Layer: Data access.
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

final class UserRepository
{
    // Finds a user by their unique username.
    public function findByUsername(string $username): ?array
    {
        $query = db()->prepare(
            'SELECT user_id, username, password_hash, role
             FROM users
             WHERE username = ?
             LIMIT 1'
        );
        $query->execute([$username]);
        return $query->fetch() ?: null;
    }

    // Returns whether the system has any accounts.
    public function hasAccounts(): bool
    {
        $query = db()->prepare('SELECT COUNT(*) FROM users');
        $query->execute();
        return (int) $query->fetchColumn() > 0;
    }

    // Creates an account and stores only a password hash.
    public function create(string $username, string $passwordHash): int
    {
        $query = db()->prepare(
            "INSERT INTO users (username, password_hash, role)
             VALUES (?, ?, 'admin')"
        );
        $query->execute([$username, $passwordHash]);
        return (int) db()->lastInsertId();
    }
}
