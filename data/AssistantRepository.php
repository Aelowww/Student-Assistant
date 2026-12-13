<?php
// Layer: Data access.
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

final class AssistantRepository
{
    // Creates a student login and pending assistant record atomically.
    public function registerStudentAssistant(array $registration): int
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $userQuery = $pdo->prepare(
                "INSERT INTO users (username, password_hash, role)
                 VALUES (?, ?, 'student_assistant')"
            );
            $userQuery->execute([$registration['username'], $registration['passwordHash']]);
            $userId = (int) $pdo->lastInsertId();
            $studentNo = 'REG' . str_pad((string) $userId, 10, '0', STR_PAD_LEFT);
            $assistantQuery = $pdo->prepare(
                "INSERT INTO student_assistants
                 (user_id, student_no, first_name, last_name, course, year_level, status)
                 VALUES (?, ?, ?, ?, 'Pending', 1, 'Inactive')"
            );
            $assistantQuery->execute([
                $userId,
                $studentNo,
                $registration['first'],
                $registration['last'],
            ]);

            $pdo->commit();
            return $userId;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    // Lists assistants, optionally limited to one signed-in student.
    public function all(?int $userId = null): array
    {
        $sql = 'SELECT sa.sa_id AS assistantKey, sa.user_id AS userId,
                       sa.student_no AS id, sa.first_name AS first, sa.last_name AS last,
                       sa.course, sa.year_level AS year, sa.contact_no AS contact, sa.status
                FROM student_assistants sa';
        if ($userId !== null) {
            $sql .= ' WHERE sa.user_id = ?';
        }
        $sql .= ' ORDER BY sa.last_name, sa.first_name';
        $query = db()->prepare($sql);
        $query->execute($userId === null ? [] : [$userId]);
        return $query->fetchAll();
    }

    // Finds an assistant by the student number used by the UI.
    public function find(string $studentNo): ?array
    {
        $query = db()->prepare(
            'SELECT sa_id AS assistantKey, user_id AS userId, student_no AS id,
                    student_no AS studentNo,
                    first_name AS first, last_name AS last, course,
                    year_level AS year, contact_no AS contact, status
             FROM student_assistants
             WHERE student_no = ?'
        );
        $query->execute([$studentNo]);
        return $query->fetch() ?: null;
    }

    // Finds the assistant record linked to a signed-in account.
    public function findByUserId(int $userId): ?array
    {
        $query = db()->prepare(
            'SELECT sa_id AS assistantKey, user_id AS userId, student_no AS id,
                    student_no AS studentNo,
                    first_name AS first, last_name AS last, course,
                    year_level AS year, contact_no AS contact, status
             FROM student_assistants
             WHERE user_id = ?'
        );
        $query->execute([$userId]);
        return $query->fetch() ?: null;
    }

    // Saves an assistant and an optional linked login atomically.
    public function save(array $assistant, ?string $oldStudentNo = null): void
    {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $userId = null;
            if (!empty($assistant['loginUsername'])) {
                $userQuery = $pdo->prepare(
                    'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)'
                );
                $userQuery->execute([
                    $assistant['loginUsername'],
                    $assistant['loginPasswordHash'],
                    $assistant['loginRole'],
                ]);
                $userId = (int) $pdo->lastInsertId();
            }

            if ($oldStudentNo !== null) {
                $query = $pdo->prepare(
                    'UPDATE student_assistants
                     SET student_no = ?, first_name = ?, last_name = ?, course = ?,
                         year_level = ?, contact_no = ?, status = ?
                     WHERE student_no = ?'
                );
                $query->execute([
                    $assistant['id'], $assistant['first'], $assistant['last'],
                    $assistant['course'], $assistant['year'], $assistant['contact'] ?: null,
                    $assistant['status'], $oldStudentNo,
                ]);
            } else {
                $query = $pdo->prepare(
                    'INSERT INTO student_assistants
                     (user_id, student_no, first_name, last_name, course, year_level, contact_no, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $query->execute([
                    $userId, $assistant['id'], $assistant['first'], $assistant['last'],
                    $assistant['course'], $assistant['year'], $assistant['contact'] ?: null,
                    $assistant['status'],
                ]);
            }
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    // Deletes an assistant; dependent schedules and attendance cascade in MySQL.
    public function delete(string $studentNo): void
    {
        $query = db()->prepare('DELETE FROM student_assistants WHERE student_no = ?');
        $query->execute([$studentNo]);
    }
}
