<?php
// Layer: Data access.
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

final class AttendanceRepository
{
    // Lists attendance records filtered by date, assistant, or account.
    public function all(?string $from, ?string $to, ?string $studentNo = null, ?int $userId = null): array
    {
        $sql = 'SELECT a.attendance_id AS id, sa.student_no AS assistantId,
                       a.schedule_id AS scheduleId, a.attendance_date AS `date`,
                       TIME_FORMAT(a.time_in, "%H:%i") AS timeIn,
                       TIME_FORMAT(a.time_out, "%H:%i") AS timeOut,
                       a.minutes_late AS minutesLate, a.status
                FROM attendance a
                JOIN student_assistants sa ON sa.sa_id = a.sa_id';
        $conditions = [];
        $values = [];
        if ($from !== null) {
            $conditions[] = 'a.attendance_date >= ?';
            $values[] = $from;
        }
        if ($to !== null) {
            $conditions[] = 'a.attendance_date <= ?';
            $values[] = $to;
        }
        if ($studentNo !== null) {
            $conditions[] = 'sa.student_no = ?';
            $values[] = $studentNo;
        }
        if ($userId !== null) {
            $conditions[] = 'sa.user_id = ?';
            $values[] = $userId;
        }
        if ($conditions) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY a.attendance_date DESC, a.time_in DESC';
        $query = db()->prepare($sql);
        $query->execute($values);
        return $query->fetchAll();
    }

    // Finds the unique record for an assistant and date.
    public function forDay(string $date, string $studentNo): ?array
    {
        $query = db()->prepare(
            'SELECT a.attendance_id AS id, sa.student_no AS assistantId,
                    a.schedule_id AS scheduleId, a.attendance_date AS `date`,
                    TIME_FORMAT(a.time_in, "%H:%i") AS timeIn,
                    TIME_FORMAT(a.time_out, "%H:%i") AS timeOut,
                    a.minutes_late AS minutesLate, a.status
             FROM attendance a
             JOIN student_assistants sa ON sa.sa_id = a.sa_id
             WHERE a.attendance_date = ? AND sa.student_no = ?'
        );
        $query->execute([$date, $studentNo]);
        return $query->fetch() ?: null;
    }

    // Checks whether an attendance identifier still exists.
    public function exists(int $id): bool
    {
        $query = db()->prepare('SELECT COUNT(*) FROM attendance WHERE attendance_id = ?');
        $query->execute([$id]);
        return (int) $query->fetchColumn() > 0;
    }

    // Inserts or updates an attendance row using student and schedule identifiers.
    public function save(array $attendance, ?int $id = null): int
    {
        $pdo = db();
        $findAssistant = $pdo->prepare('SELECT sa_id FROM student_assistants WHERE student_no = ?');
        $findAssistant->execute([$attendance['assistantId']]);
        $assistantId = $findAssistant->fetchColumn();
        $scheduleId = $attendance['scheduleId'] !== '' ? $attendance['scheduleId'] : null;
        $timeIn = $attendance['timeIn'] !== '' ? $attendance['timeIn'] : null;
        $timeOut = $attendance['timeOut'] !== '' ? $attendance['timeOut'] : null;
        if ($id !== null) {
            $query = $pdo->prepare(
                'UPDATE attendance
                 SET sa_id = ?, schedule_id = ?, attendance_date = ?, time_in = ?,
                     time_out = ?, minutes_late = ?, status = ?
                 WHERE attendance_id = ?'
            );
            $query->execute([
                $assistantId, $scheduleId, $attendance['date'], $timeIn, $timeOut,
                $attendance['minutesLate'], $attendance['status'], $id,
            ]);
            return $id;
        }

        $query = $pdo->prepare(
            'INSERT INTO attendance
             (sa_id, schedule_id, attendance_date, time_in, time_out, minutes_late, status)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $query->execute([
            $assistantId, $scheduleId, $attendance['date'], $timeIn, $timeOut,
            $attendance['minutesLate'], $attendance['status'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    // Deletes an attendance record by its database identifier.
    public function delete(int $id): void
    {
        $query = db()->prepare('DELETE FROM attendance WHERE attendance_id = ?');
        $query->execute([$id]);
    }

    // Inserts service-approved absence candidates atomically without duplicate daily rows.
    public function markAbsences(array $candidates): int
    {
        if (!$candidates) {
            return 0;
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $query = $pdo->prepare(
                'INSERT IGNORE INTO attendance
                 (sa_id, schedule_id, attendance_date, time_in, time_out, minutes_late, status)
                 SELECT sa.sa_id, ?, ?, NULL, NULL, 0, ?
                 FROM student_assistants sa
                 WHERE sa.sa_id = ? AND sa.status = "Active"'
            );
            $inserted = 0;
            foreach ($candidates as $candidate) {
                $query->execute([
                    $candidate['scheduleId'],
                    $candidate['date'],
                    $candidate['status'],
                    $candidate['assistantKey'],
                ]);
                $inserted += $query->rowCount();
            }
            $pdo->commit();
            return $inserted;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }
}
