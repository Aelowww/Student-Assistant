<?php
// Layer: Business logic.
declare(strict_types=1);

require_once __DIR__ . '/../data/AssistantRepository.php';

final class RegistrationService
{
    private AssistantRepository $assistants;

    // Prepares the repository used to create public student assistant accounts.
    public function __construct(?AssistantRepository $assistants = null)
    {
        $this->assistants = $assistants ?? new AssistantRepository();
    }

    // Validates registration fields and creates a student-only linked account.
    public function registerStudentAssistant(array $input): array
    {
        $fullName = preg_replace('/\s+/u', ' ', trim((string) ($input['fullName'] ?? '')));
        $nameParts = explode(' ', $fullName, 2);
        $registration = [
            'first' => $nameParts[0] ?? '',
            'last' => $nameParts[1] ?? '',
            'username' => trim((string) ($input['username'] ?? '')),
            'password' => (string) ($input['password'] ?? ''),
            'confirm' => (string) ($input['confirm'] ?? ''),
        ];

        if (count($nameParts) < 2 || $registration['last'] === '') {
            throw new DomainException('Enter your full name, including your family name.');
        }
        if (
            $this->textLength($registration['first']) > 50
            || $this->textLength($registration['last']) > 50
        ) {
            throw new DomainException('Your name is too long.');
        }
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $registration['username'])) {
            throw new DomainException('Use a 3–50 character username with letters, numbers, dots, dashes, or underscores.');
        }
        if (strlen($registration['password']) < 10) {
            throw new DomainException('Use a password with at least 10 characters.');
        }
        if ($registration['password'] !== $registration['confirm']) {
            throw new DomainException('The passwords do not match.');
        }

        $registration['passwordHash'] = password_hash($registration['password'], PASSWORD_DEFAULT);
        $userId = $this->assistants->registerStudentAssistant($registration);
        return [
            'id' => $userId,
            'username' => $registration['username'],
            'role' => 'student_assistant',
        ];
    }

    // Counts UTF-8 characters for the database field limits.
    private function textLength(string $value): int
    {
        $matches = [];
        if (preg_match_all('/./us', $value, $matches) === false) {
            return PHP_INT_MAX;
        }
        return count($matches[0]);
    }
}
