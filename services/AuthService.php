<?php
// Layer: Business logic.
declare(strict_types=1);

require_once __DIR__ . '/../data/UserRepository.php';

final class AuthService
{
    private UserRepository $users;

    // Prepares account access operations.
    public function __construct(?UserRepository $users = null)
    {
        $this->users = $users ?? new UserRepository();
    }

    // Returns initial setup state without exposing account data.
    public function bootstrap(): array
    {
        return ['needsSetup' => !$this->users->hasAccounts()];
    }

    // Validates credentials and applies the session-based failed-login limit.
    public function login(
        string $username,
        string $password,
        int $now,
        int $failures,
        int $lockedUntil
    ): array
    {
        if ($lockedUntil > $now) {
            return [
                'actor' => null,
                'status' => 429,
                'error' => 'Too many failed attempts. Try again in five minutes.',
                'failures' => $failures,
                'lockedUntil' => $lockedUntil,
            ];
        }

        $user = $this->users->findByUsername($username);
        if (
            !$user
            || !in_array($user['role'], ['admin', 'student_assistant'], true)
            || !password_verify($password, $user['password_hash'])
        ) {
            $failures++;
            $lockedUntil = 0;
            $status = 401;
            $error = 'Username or password is incorrect.';
            if ($failures >= 5) {
                $failures = 0;
                $lockedUntil = $now + 300;
                $status = 429;
                $error = 'Too many failed attempts. Try again in five minutes.';
            }
            return [
                'actor' => null,
                'status' => $status,
                'error' => $error,
                'failures' => $failures,
                'lockedUntil' => $lockedUntil,
            ];
        }

        return [
            'actor' => [
                'id' => (int) $user['user_id'],
                'username' => $user['username'],
                'role' => $user['role'],
            ],
            'status' => 200,
            'error' => null,
            'failures' => 0,
            'lockedUntil' => 0,
        ];
    }

    // Creates the only account allowed before first use.
    public function setupAdmin(string $username, string $password): array
    {
        if ($this->users->hasAccounts()) {
            throw new DomainException('An account already exists.');
        }

        $this->validateCredentials($username, $password);
        $id = $this->users->create($username, password_hash($password, PASSWORD_DEFAULT));
        return ['id' => $id, 'username' => $username, 'role' => 'admin'];
    }

    // Validates account names and enforces the password length rule.
    private function validateCredentials(string $username, string $password): void
    {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            throw new DomainException('Use a 3–50 character username with letters, numbers, dots, dashes, or underscores.');
        }

        if (strlen($password) < 10) {
            throw new DomainException('Use a password with at least 10 characters.');
        }
    }
}
