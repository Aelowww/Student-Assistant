<?php
// Layer: Data access.
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

final class ScheduleRepository
{
    // Lists schedules, optionally limited to one student's account.
    public function all(?int $userId = null): array
    {
        $sql = 'SELECT sc.schedule_id AS id, sa.student_no AS assistantId,
                       sc.day_of_week AS day,
                       TIME_FORMAT(sc.time_in, "%H:%i") AS `in`,
                       TIME_FORMAT(sc.time_out, "%H:%i") AS `out`
                FROM schedules sc
                JOIN student_assistants sa ON sa.sa_id = sc.sa_id';
        if ($userId !== null) {
            $sql .= ' WHERE sa.user_id = ?';
        }
        $sql .= ' ORDER BY FIELD(sc.day_of_week, "Mon", "Tue", "Wed", "Thu", "Fri", "Sat", "Sun"), sc.time_in';
        $query = db()->prepare($sql);
        $query->execute($userId === null ? [] : [$userId]);
        return $query->fetchAll();
    }

    // Finds the earliest shift for an assistant on a date's weekday.
    public function earliestForDate(string $studentNo, string $day): ?array
    {
        $query = db()->prepare(
            'SELECT sc.schedule_id AS id, sa.student_no AS assistantId,
                    sc.day_of_week AS day,
                    TIME_FORMAT(sc.time_in, "%H:%i") AS `in`,
                    TIME_FORMAT(sc.time_out, "%H:%i") AS `out`
             FROM schedules sc
             JOIN student_assistants sa ON sa.sa_id = sc.sa_id
             WHERE sa.student_no = ? AND sc.day_of_week = ?
             ORDER BY sc.time_in, sc.schedule_id
             LIMIT 1'
        );
        $query->execute([$studentNo, $day]);
        return $query->fetch() ?: null;
    }

    // Checks whether a schedule identifier still exists.
    public function exists(int $id): bool
    {
        $query = db()->prepare('SELECT COUNT(*) FROM schedules WHERE schedule_id = ?');
        $query->execute([$id]);
        return (int) $query->fetchColumn() > 0;
    }

    // Saves a schedule using the public student number.
    public function save(array $schedule, ?int $id = null): int
    {
        $pdo = db();
        $find = $pdo->prepare('SELECT sa_id FROM student_assistants WHERE student_no = ?');
        $find->execute([$schedule['assistantId']]);
        $assistantId = $find->fetchColumn();
        if ($id !== null) {
            $query = $pdo->prepare(
                'UPDATE schedules
                 SET sa_id = ?, day_of_week = ?, time_in = ?, time_out = ?
                 WHERE schedule_id = ?'
            );
            $query->execute([$assistantId, $schedule['day'], $schedule['in'], $schedule['out'], $id]);
            return $id;
        }

        $query = $pdo->prepare(
            'INSERT INTO schedules (sa_id, day_of_week, time_in, time_out)
             VALUES (?, ?, ?, ?)'
        );
        $query->execute([$assistantId, $schedule['day'], $schedule['in'], $schedule['out']]);
        return (int) $pdo->lastInsertId();
    }

    // Deletes a schedule by its database identifier.
    public function delete(int $id): void
    {
        $query = db()->prepare('DELETE FROM schedules WHERE schedule_id = ?');
        $query->execute([$id]);
    }
}
