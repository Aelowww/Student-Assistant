<?php
// Layer: Presentation controller.
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';
require_once __DIR__ . '/services/AuthService.php';
require_once __DIR__ . '/services/AttendanceService.php';
require_once __DIR__ . '/services/RegistrationService.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// Sends one JSON response and ends the request.
function respond(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Reads a JSON request body as an associative array.
function requestBody(): array
{
    $decoded = json_decode(file_get_contents('php://input') ?: '{}', true);
    return is_array($decoded) ? $decoded : [];
}

// Requires a valid signed-in session and CSRF token.
function requireSession(): array
{
    if (empty($_SESSION['user'])) {
        respond(['error' => 'Please sign in to continue.'], 401);
    }
    requireCsrf();
    return $_SESSION['user'];
}

// Requires the administrator role for restricted controller actions.
function requireAdmin(array $actor): void
{
    if (($actor['role'] ?? '') !== 'admin') {
        respond(['error' => 'Administrator access is required.'], 403);
    }
}

// Checks the token created during bootstrap against the request header.
function requireCsrf(): void
{
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $provided)) {
        respond(['error' => 'Your session token expired. Refresh the page and try again.'], 419);
    }
}

// Converts an optional request value to the integer form expected by services.
function parseId(mixed $value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    return (int) $value;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = (string) ($_GET['action'] ?? '');
    $input = $method === 'POST' ? requestBody() : [];
    $auth = new AuthService();
    $attendance = new AttendanceService();

    if ($method === 'GET' && $action === 'bootstrap') {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        $state = $auth->bootstrap();
        respond([
            'ok' => true,
            'csrf' => $_SESSION['csrf'],
            'authenticated' => !empty($_SESSION['user']),
            'user' => $_SESSION['user'] ?? null,
            'needsSetup' => $state['needsSetup'],
        ]);
    }

    if ($method === 'POST' && in_array($action, ['login', 'setup'], true)) {
        requireCsrf();
        if ($action === 'login') {
            $attempt = $auth->login(
                trim((string) ($input['username'] ?? '')),
                (string) ($input['password'] ?? ''),
                time(),
                (int) ($_SESSION['login_failures'] ?? 0),
                (int) ($_SESSION['login_locked_until'] ?? 0)
            );
            $_SESSION['login_failures'] = $attempt['failures'];
            $_SESSION['login_locked_until'] = $attempt['lockedUntil'];
            if ($attempt['actor'] === null) {
                respond(['error' => $attempt['error']], $attempt['status']);
            }
            $actor = $attempt['actor'];
        } else {
            $actor = $auth->setupAdmin(
                trim((string) ($input['username'] ?? '')),
                (string) ($input['password'] ?? '')
            );
        }
        session_regenerate_id(true);
        $_SESSION['user'] = $actor;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        respond(['ok' => true, 'user' => $actor, 'csrf' => $_SESSION['csrf']]);
    }

    if ($method === 'POST' && $action === 'register') {
        requireCsrf();
        if ($auth->bootstrap()['needsSetup']) {
            respond(['error' => 'The administrator must complete first-run setup before student registration is available.'], 403);
        }
        $actor = (new RegistrationService())->registerStudentAssistant($input);
        session_regenerate_id(true);
        $_SESSION['user'] = $actor;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        respond(['ok' => true, 'user' => $actor, 'csrf' => $_SESSION['csrf']]);
    }

    if ($method === 'GET') {
        $actor = requireSession();
        if ($action === 'dashboard') {
            respond(['ok' => true, 'data' => $attendance->dashboard($actor)]);
        }
        if ($action === 'assistants') {
            respond(['ok' => true, 'data' => $attendance->assistants($actor)]);
        }
        if ($action === 'schedules') {
            respond(['ok' => true, 'data' => $attendance->schedules($actor)]);
        }
        if ($action === 'attendance') {
            respond(['ok' => true, 'data' => $attendance->attendance(
                $actor,
                isset($_GET['from']) ? (string) $_GET['from'] : null,
                isset($_GET['to']) ? (string) $_GET['to'] : null,
                isset($_GET['assistantId']) ? (string) $_GET['assistantId'] : null
            )]);
        }
        if ($action === 'report') {
            requireAdmin($actor);
            respond(['ok' => true, 'data' => $attendance->report(
                $actor,
                isset($_GET['from']) ? (string) $_GET['from'] : null,
                isset($_GET['to']) ? (string) $_GET['to'] : null,
                isset($_GET['assistantId']) && $_GET['assistantId'] !== 'all'
                    ? (string) $_GET['assistantId']
                    : null
            )]);
        }
    }

    if ($method === 'POST') {
        if ($action === 'logout') {
            requireSession();
            $_SESSION = [];
            session_regenerate_id(true);
            $_SESSION = [];
            session_destroy();
            respond(['ok' => true]);
        }

        $actor = requireSession();
        if (in_array($action, [
            'saveAssistant', 'deleteAssistant', 'saveSchedule', 'deleteSchedule',
            'saveAttendance', 'deleteAttendance', 'markAbsences',
        ], true)) {
            requireAdmin($actor);
        }

        if ($action === 'saveAssistant') {
            $attendance->saveAssistant(
                $actor,
                is_array($input['assistant'] ?? null) ? $input['assistant'] : [],
                isset($input['oldStudentNo']) ? (string) $input['oldStudentNo'] : null
            );
            respond(['ok' => true]);
        }
        if ($action === 'deleteAssistant') {
            $attendance->deleteAssistant($actor, (string) ($input['studentNo'] ?? ''));
            respond(['ok' => true]);
        }
        if ($action === 'saveSchedule') {
            $id = $attendance->saveSchedule(
                $actor,
                is_array($input['schedule'] ?? null) ? $input['schedule'] : [],
                parseId($input['id'] ?? null)
            );
            respond(['ok' => true, 'id' => $id]);
        }
        if ($action === 'deleteSchedule') {
            $attendance->deleteSchedule($actor, parseId($input['id'] ?? null) ?? 0);
            respond(['ok' => true]);
        }
        if ($action === 'clockIn') {
            respond(['ok' => true, 'data' => $attendance->clockIn(
                $actor,
                isset($input['assistantId']) ? (string) $input['assistantId'] : null
            )]);
        }
        if ($action === 'clockOut') {
            respond(['ok' => true, 'data' => $attendance->clockOut(
                $actor,
                isset($input['assistantId']) ? (string) $input['assistantId'] : null
            )]);
        }
        if ($action === 'saveAttendance') {
            $id = $attendance->saveAttendance(
                $actor,
                is_array($input['attendance'] ?? null) ? $input['attendance'] : [],
                parseId($input['id'] ?? null)
            );
            respond(['ok' => true, 'id' => $id]);
        }
        if ($action === 'deleteAttendance') {
            $attendance->deleteAttendance($actor, parseId($input['id'] ?? null) ?? 0);
            respond(['ok' => true]);
        }
        if ($action === 'markAbsences') {
            $inserted = $attendance->markAbsences($actor, (string) ($input['date'] ?? ''));
            respond(['ok' => true, 'inserted' => $inserted]);
        }
    }

    respond(['error' => 'Unknown action or request method.'], 404);
} catch (DomainException $error) {
    $message = $error->getMessage();
    $isAccessError = str_contains($message, 'access')
        || str_contains($message, 'linked to a student assistant');
    $status = $isAccessError ? 403 : 422;
    respond(['error' => $message], $status);
} catch (PDOException $error) {
    error_log((string) $error);
    $duplicate = (string) $error->getCode() === '23000';
    respond([
        'error' => $duplicate
            ? 'That username, student number, or attendance record already exists.'
            : 'Could not save to MySQL. Check that the database is running and configured.',
    ], $duplicate ? 409 : 500);
} catch (Throwable $error) {
    error_log((string) $error);
    respond(['error' => 'A server error occurred. Check the PHP error log.'], 500);
}
