<?php
// Layer: Business logic.
declare(strict_types=1);

require_once __DIR__ . '/../data/AssistantRepository.php';
require_once __DIR__ . '/../data/ScheduleRepository.php';
require_once __DIR__ . '/../data/AttendanceRepository.php';

final class AttendanceService
{
    private const LATE_GRACE_MINUTES = 10;

    private AssistantRepository $assistants;
    private ScheduleRepository $schedules;
    private AttendanceRepository $attendance;

    // Prepares the repositories used by attendance operations.
    public function __construct(
        ?AssistantRepository $assistants = null,
        ?ScheduleRepository $schedules = null,
        ?AttendanceRepository $attendance = null
    ) {
        $this->assistants = $assistants ?? new AssistantRepository();
        $this->schedules = $schedules ?? new ScheduleRepository();
        $this->attendance = $attendance ?? new AttendanceRepository();
    }

    // Returns the correct dashboard data and creates recent missing absences for admins.
    public function dashboard(array $actor): array
    {
        if ($actor['role'] === 'admin') {
            $today = new DateTimeImmutable('today');
            $dates = [];
            for ($daysAgo = 30; $daysAgo >= 1; $daysAgo--) {
                $date = $today->modify('-' . $daysAgo . ' days');
                $dates[] = $date->format('Y-m-d');
            }
            $this->createMissingAbsences($dates);
            return ['role' => 'admin'];
        }

        $assistant = $this->requireOwnAssistant($actor);
        return [
            'role' => 'student_assistant',
            'assistant' => $assistant,
        ];
    }

    // Lists assistants for administrators only.
    public function assistants(array $actor): array
    {
        $this->requireAdmin($actor);
        return $this->assistants->all();
    }

    // Lists all schedules for admins or only the signed-in assistant's schedules.
    public function schedules(array $actor): array
    {
        if ($actor['role'] === 'admin') {
            return $this->schedules->all();
        }
        $this->requireOwnAssistant($actor);
        return $this->schedules->all((int) $actor['id']);
    }

    // Lists attendance in a validated date range, respecting account ownership.
    public function attendance(array $actor, ?string $from, ?string $to, ?string $studentNo = null): array
    {
        $this->validateRange($from, $to);
        if ($actor['role'] === 'admin') {
            return $this->attendance->all($from, $to, $studentNo);
        }
        $this->requireOwnAssistant($actor);
        return $this->attendance->all($from, $to, null, (int) $actor['id']);
    }

    // Builds report totals and a per-assistant summary for administrators.
    public function report(array $actor, ?string $from, ?string $to, ?string $studentNo = null): array
    {
        $this->requireAdmin($actor);
        $rows = $this->attendance($actor, $from, $to, $studentNo);
        $summary = [];
        foreach ($rows as $row) {
            $key = $row['assistantId'];
            if (!isset($summary[$key])) {
                $assistant = $this->assistants->find($key);
                $summary[$key] = [
                    'assistantId' => $key,
                    'name' => trim(($assistant['first'] ?? '') . ' ' . ($assistant['last'] ?? '')),
                    'present' => 0,
                    'late' => 0,
                    'absent' => 0,
                    'minutesLate' => 0,
                ];
            }
            $summary[$key][strtolower($row['status'])]++;
            $summary[$key]['minutesLate'] += (int) $row['minutesLate'];
        }

        $totals = ['present' => 0, 'late' => 0, 'absent' => 0, 'minutesLate' => 0];
        foreach ($summary as $item) {
            $totals['present'] += $item['present'];
            $totals['late'] += $item['late'];
            $totals['absent'] += $item['absent'];
            $totals['minutesLate'] += $item['minutesLate'];
        }
        return ['totals' => $totals, 'summary' => array_values($summary), 'records' => $rows];
    }

    // Validates and saves an assistant, optionally linking a new login account.
    public function saveAssistant(array $actor, array $assistant, ?string $oldStudentNo = null): void
    {
        $this->requireAdmin($actor);
        foreach (['id', 'first', 'last', 'course', 'status'] as $field) {
            if (trim((string) ($assistant[$field] ?? '')) === '') {
                throw new DomainException('Complete all required student fields.');
            }
        }
        if (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $assistant['id'])) {
            throw new DomainException('Student number may contain 3–20 letters, numbers, or hyphens.');
        }
        if ($oldStudentNo !== null) {
            if (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $oldStudentNo) || !$this->assistants->find($oldStudentNo)) {
                throw new DomainException('That student assistant no longer exists.');
            }
        }
        foreach (['first' => 50, 'last' => 50, 'course' => 50, 'contact' => 20] as $field => $limit) {
            if ($this->textLength((string) ($assistant[$field] ?? '')) > $limit) {
                throw new DomainException('One or more student fields exceed the allowed length.');
            }
        }
        $assistant['year'] = filter_var($assistant['year'] ?? null, FILTER_VALIDATE_INT);
        if ($assistant['year'] === false || $assistant['year'] < 1 || $assistant['year'] > 8) {
            throw new DomainException('Year level must be between 1 and 8.');
        }
        if (!in_array($assistant['status'], ['Active', 'Inactive'], true)) {
            throw new DomainException('Choose a valid status.');
        }
        if (
            $assistant['status'] === 'Active'
            && (preg_match('/^REG\d{10}$/', $assistant['id']) || strcasecmp($assistant['course'], 'Pending') === 0)
        ) {
            throw new DomainException('Complete the student number and course before activating this account.');
        }
        $assistant['loginUsername'] = trim((string) ($assistant['loginUsername'] ?? ''));
        $assistant['loginPassword'] = (string) ($assistant['loginPassword'] ?? '');
        if ($assistant['loginUsername'] !== '') {
            $this->validateAccount($assistant['loginUsername'], $assistant['loginPassword']);
            if ($oldStudentNo !== null) {
                throw new DomainException('A login can only be linked when adding an assistant.');
            }
            $assistant['loginPasswordHash'] = password_hash($assistant['loginPassword'], PASSWORD_DEFAULT);
            $assistant['loginRole'] = 'student_assistant';
        } elseif ($assistant['loginPassword'] !== '') {
            throw new DomainException('Enter a login username to create an assistant account.');
        }
        $this->assistants->save($assistant, $oldStudentNo);
    }

    // Deletes an assistant after enforcing administrator access.
    public function deleteAssistant(array $actor, string $studentNo): void
    {
        $this->requireAdmin($actor);
        if (!preg_match('/^[A-Za-z0-9-]{3,20}$/', $studentNo)) {
            throw new DomainException('Choose a valid student number.');
        }
        if (!$this->assistants->find($studentNo)) {
            throw new DomainException('That student assistant no longer exists.');
        }
        $this->assistants->delete($studentNo);
    }

    // Validates and saves an assistant shift.
    public function saveSchedule(array $actor, array $schedule, ?int $id = null): int
    {
        $this->requireAdmin($actor);
        if (!in_array($schedule['day'] ?? '', ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], true)) {
            throw new DomainException('Choose a valid day.');
        }
        if (!$this->assistants->find((string) ($schedule['assistantId'] ?? ''))) {
            throw new DomainException('Select a valid assistant.');
        }
        if ($id !== null && $id < 1) {
            throw new DomainException('Choose a valid schedule.');
        }
        if ($id !== null && !$this->schedules->exists($id)) {
            throw new DomainException('That schedule no longer exists.');
        }
        if (!$this->validTime($schedule['in'] ?? '') || !$this->validTime($schedule['out'] ?? '') || $schedule['out'] <= $schedule['in']) {
            throw new DomainException('Enter a valid shift; time out must be after time in.');
        }
        return $this->schedules->save($schedule, $id);
    }

    // Deletes a shift after enforcing administrator access.
    public function deleteSchedule(array $actor, int $id): void
    {
        $this->requireAdmin($actor);
        if ($id < 1) {
            throw new DomainException('Choose a valid schedule.');
        }
        if (!$this->schedules->exists($id)) {
            throw new DomainException('That schedule no longer exists.');
        }
        $this->schedules->delete($id);
    }

    // Creates or updates today's check-in and computes status on the server.
    public function clockIn(array $actor, ?string $studentNo = null): array
    {
        $studentNo = $this->clockStudentNo($actor, $studentNo);
        $assistant = $this->assistants->find($studentNo);
        if (!$assistant || $assistant['status'] !== 'Active') {
            throw new DomainException('Only an active assistant can record attendance.');
        }
        $today = date('Y-m-d');
        $schedule = $this->schedules->earliestForDate($studentNo, date('D'));
        if (!$schedule) {
            throw new DomainException('There is no shift scheduled for today.');
        }
        $existing = $this->attendance->forDay($today, $studentNo);
        if ($existing && !empty($existing['timeIn'])) {
            throw new DomainException('Time in has already been recorded for today.');
        }

        $timeIn = date('H:i');
        $minutesLate = $this->minutesLate($timeIn, $schedule['in']);
        $record = [
            'assistantId' => $studentNo,
            'scheduleId' => (string) $schedule['id'],
            'date' => $today,
            'timeIn' => $timeIn,
            'timeOut' => $existing['timeOut'] ?? '',
            'minutesLate' => $minutesLate,
            'status' => $this->attendanceStatus($timeIn, $schedule['in']),
        ];
        $this->attendance->save($record, $existing ? (int) $existing['id'] : null);
        return $this->attendance->forDay($today, $studentNo);
    }

    // Saves today's checkout for the signed-in assistant or selected admin assistant.
    public function clockOut(array $actor, ?string $studentNo = null): array
    {
        $studentNo = $this->clockStudentNo($actor, $studentNo);
        $record = $this->attendance->forDay(date('Y-m-d'), $studentNo);
        if (!$record || empty($record['timeIn'])) {
            throw new DomainException('Record time in before time out.');
        }
        if (!empty($record['timeOut'])) {
            throw new DomainException('Time out has already been recorded for today.');
        }
        $record['timeOut'] = date('H:i');
        if ($record['timeOut'] < $record['timeIn']) {
            throw new DomainException('Time out must be after time in.');
        }
        $this->attendance->save($record, (int) $record['id']);
        return $this->attendance->forDay(date('Y-m-d'), $studentNo);
    }

    // Validates and saves an administrator-edited attendance record.
    public function saveAttendance(array $actor, array $record, ?int $id = null): int
    {
        $this->requireAdmin($actor);
        if ($id !== null && $id < 1) {
            throw new DomainException('Choose a valid attendance record.');
        }
        if ($id !== null && !$this->attendance->exists($id)) {
            throw new DomainException('That attendance record no longer exists.');
        }
        $this->validateDate($record['date'] ?? '');
        $assistant = $this->assistants->find((string) ($record['assistantId'] ?? ''));
        if (!$assistant) {
            throw new DomainException('Select a valid assistant.');
        }
        if (!empty($record['timeIn']) && !$this->validTime($record['timeIn'])) {
            throw new DomainException('Enter a valid time in.');
        }
        if (!empty($record['timeOut']) && !$this->validTime($record['timeOut'])) {
            throw new DomainException('Enter a valid time out.');
        }
        if (!in_array($record['status'] ?? '', ['Auto', 'Absent'], true)) {
            throw new DomainException('Choose automatic status or mark the record absent.');
        }
        if ($record['status'] !== 'Absent' && empty($record['timeIn'])) {
            throw new DomainException('A time in is required unless the assistant is absent.');
        }
        if (!empty($record['timeOut']) && !empty($record['timeIn']) && $record['timeOut'] < $record['timeIn']) {
            throw new DomainException('Time out must be after time in.');
        }

        $schedule = $this->schedules->earliestForDate(
            $assistant['id'],
            date('D', strtotime($record['date']))
        );
        if (!$schedule) {
            throw new DomainException('There is no shift for this assistant on that date.');
        }
        $record['scheduleId'] = $schedule ? (string) $schedule['id'] : '';
        if ($record['status'] === 'Absent') {
            $record['timeIn'] = '';
            $record['timeOut'] = '';
        }
        $record['minutesLate'] = $record['status'] === 'Absent'
            ? 0
            : $this->minutesLate($record['timeIn'], $schedule['in']);
        $record['status'] = $record['status'] === 'Absent'
            ? 'Absent'
            : $this->attendanceStatus($record['timeIn'], $schedule['in']);
        return $this->attendance->save($record, $id);
    }

    // Deletes an attendance row after enforcing administrator access.
    public function deleteAttendance(array $actor, int $id): void
    {
        $this->requireAdmin($actor);
        if ($id < 1) {
            throw new DomainException('Choose a valid attendance record.');
        }
        if (!$this->attendance->exists($id)) {
            throw new DomainException('That attendance record no longer exists.');
        }
        $this->attendance->delete($id);
    }

    // Marks every eligible assistant absent for a validated past date.
    public function markAbsences(array $actor, string $date): int
    {
        $this->requireAdmin($actor);
        $this->validateDate($date);
        if ($date >= date('Y-m-d')) {
            throw new DomainException('Absences can only be marked for a past date.');
        }
        return $this->createMissingAbsences([$date]);
    }

    // Enforces administrator-only operations.
    private function requireAdmin(array $actor): void
    {
        if (($actor['role'] ?? '') !== 'admin') {
            throw new DomainException('Administrator access is required.');
        }
    }

    // Finds the current student's assistant record or rejects an unlinked account.
    private function requireOwnAssistant(array $actor): array
    {
        if (($actor['role'] ?? '') !== 'student_assistant') {
            throw new DomainException('Your account does not have access to this page.');
        }
        $assistant = $this->assistants->findByUserId((int) $actor['id']);
        if (!$assistant) {
            throw new DomainException('This account is not linked to a student assistant.');
        }
        return $assistant;
    }

    // Resolves the assistant number while preventing student account impersonation.
    private function clockStudentNo(array $actor, ?string $studentNo): string
    {
        if (($actor['role'] ?? '') === 'admin') {
            if ($studentNo === null || !$this->assistants->find($studentNo)) {
                throw new DomainException('Select a valid assistant.');
            }
            return $studentNo;
        }
        return $this->requireOwnAssistant($actor)['id'];
    }

    // Checks the late threshold and returns lateness measured from scheduled start.
    private function minutesLate(string $timeIn, string $scheduledStart): int
    {
        $minutes = (int) floor((strtotime($timeIn) - strtotime($scheduledStart)) / 60);
        return $minutes > self::LATE_GRACE_MINUTES ? $minutes : 0;
    }

    // Computes Present or Late using the configured grace period.
    private function attendanceStatus(string $timeIn, string $scheduledStart): string
    {
        $arrival = strtotime($timeIn);
        $cutoff = strtotime($scheduledStart) + (self::LATE_GRACE_MINUTES * 60);
        return $arrival <= $cutoff ? 'Present' : 'Late';
    }

    // Validates an optional date range and its endpoints.
    private function validateRange(?string $from, ?string $to): void
    {
        if ($from !== null) {
            $this->validateDate($from);
        }
        if ($to !== null) {
            $this->validateDate($to);
        }
        if ($from !== null && $to !== null && $from > $to) {
            throw new DomainException('The start date must be before the end date.');
        }
    }

    // Validates a calendar date in YYYY-MM-DD format.
    private function validateDate(string $date): void
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new DomainException('Choose a valid date.');
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        if (!checkdate($month, $day, $year)) {
            throw new DomainException('Choose a valid date.');
        }
    }

    // Validates a 24-hour time value used by attendance and schedules.
    private function validTime(string $time): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
    }

    // Counts characters in a UTF-8 field for the database column limit.
    private function textLength(string $value): int
    {
        $matches = [];
        if (preg_match_all('/./us', $value, $matches) === false) {
            return PHP_INT_MAX;
        }
        return count($matches[0]);
    }

    // Validates login credentials when an assistant account is linked.
    private function validateAccount(string $username, string $password): void
    {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
            throw new DomainException('Use a 3–50 character username with letters, numbers, dots, dashes, or underscores.');
        }
        if (strlen($password) < 10) {
            throw new DomainException('Use a password with at least 10 characters.');
        }
    }

    // Finds scheduled active assistants without records and sends insert candidates to the repository.
    private function createMissingAbsences(array $dates): int
    {
        if (!$dates) {
            return 0;
        }

        sort($dates);
        $assistants = $this->assistants->all();
        $schedules = $this->schedules->all();
        $records = $this->attendance->all($dates[0], $dates[count($dates) - 1]);
        $existing = [];
        foreach ($records as $record) {
            $existing[$record['date'] . '|' . $record['assistantId']] = true;
        }

        $candidates = [];
        $weekdays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        foreach ($dates as $date) {
            $weekday = substr($weekdays[(int) date('w', strtotime($date))], 0, 3);
            foreach ($assistants as $assistant) {
                if ($assistant['status'] !== 'Active') {
                    continue;
                }
                if (isset($existing[$date . '|' . $assistant['id']])) {
                    continue;
                }
                $matches = array_values(array_filter(
                    $schedules,
                    static fn(array $schedule): bool => $schedule['assistantId'] === $assistant['id']
                        && $schedule['day'] === $weekday
                ));
                if (!$matches) {
                    continue;
                }
                usort($matches, static fn(array $left, array $right): int =>
                    $left['in'] <=> $right['in'] ?: (int) $left['id'] <=> (int) $right['id']
                );
                $candidates[] = [
                    'assistantKey' => $assistant['assistantKey'],
                    'scheduleId' => $matches[0]['id'],
                    'date' => $date,
                    'status' => 'Absent',
                ];
            }
        }
        return $this->attendance->markAbsences($candidates);
    }
}
