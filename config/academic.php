<?php
require_once __DIR__ . '/config.php';

function getActiveAcademicYear(PDO $pdo): ?array
{
    $row = $pdo->query('SELECT id, name FROM tahun_akademik WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetch();

    return $row ?: null;
}

function getActiveSemester(PDO $pdo, ?int $academicYearId = null): ?array
{
    if ($academicYearId === null) {
        $year = getActiveAcademicYear($pdo);
        if (!$year) {
            return null;
        }
        $academicYearId = (int) $year['id'];
    }

    $stmt = $pdo->prepare('
        SELECT s.id, s.name, s.academic_year_id
        FROM semester s
        WHERE s.academic_year_id = ? AND s.is_active = 1
        ORDER BY s.id DESC
        LIMIT 1
    ');
    $stmt->execute([$academicYearId]);

    return $stmt->fetch() ?: null;
}

/**
 * @return array{year_id:int,sem_id:int,year_name:string,sem_name:string,active_year_id:int,active_sem_id:int,is_active_period:bool}|null
 */
function resolveViewPeriod(PDO $pdo, int $viewYearId = 0, int $viewSemId = 0): ?array
{
    $activeYear = getActiveAcademicYear($pdo);
    $activeSem = $activeYear ? getActiveSemester($pdo, (int) $activeYear['id']) : null;

    if (!$activeYear || !$activeSem) {
        return null;
    }

    $yearId = $viewYearId > 0 ? $viewYearId : (int) $activeYear['id'];
    $semId = $viewSemId > 0 ? $viewSemId : (int) $activeSem['id'];

    if (!validateAcademicPeriod($pdo, $yearId, $semId)) {
        $yearId = (int) $activeYear['id'];
        $semId = (int) $activeSem['id'];
    }

    $stmt = $pdo->prepare('
        SELECT ay.name AS year_name, sem.name AS sem_name
        FROM tahun_akademik ay
        JOIN semester sem ON sem.academic_year_id = ay.id AND sem.id = ?
        WHERE ay.id = ?
    ');
    $stmt->execute([$semId, $yearId]);
    $names = $stmt->fetch();

    return [
        'year_id' => $yearId,
        'sem_id' => $semId,
        'year_name' => (string) ($names['year_name'] ?? ''),
        'sem_name' => (string) ($names['sem_name'] ?? ''),
        'active_year_id' => (int) $activeYear['id'],
        'active_sem_id' => (int) $activeSem['id'],
        'is_active_period' => $yearId === (int) $activeYear['id'] && $semId === (int) $activeSem['id'],
    ];
}

function validateAcademicPeriod(PDO $pdo, int $yearId, int $semId): bool
{
    if ($yearId <= 0 || $semId <= 0) {
        return false;
    }

    $stmt = $pdo->prepare('SELECT 1 FROM semester WHERE id = ? AND academic_year_id = ? LIMIT 1');
    $stmt->execute([$semId, $yearId]);

    return (bool) $stmt->fetchColumn();
}

/**
 * @return array{year: array, sem: array}
 */
function requireActiveAcademicPeriod(PDO $pdo, ?string $redirectUrl = null): array
{
    $year = getActiveAcademicYear($pdo);
    $sem = $year ? getActiveSemester($pdo, (int) $year['id']) : null;

    if (!$year || !$sem) {
        $_SESSION['flash_error'] = $_SESSION['flash_error']
            ?? 'Tahun ajaran atau semester aktif belum diatur. Hubungi admin.';
        $target = $redirectUrl ?? route('index.php');
        header('Location: ' . $target);
        exit;
    }

    return ['year' => $year, 'sem' => $sem];
}

function setActiveAcademicYear(PDO $pdo, int $id): void
{
    $pdo->exec('UPDATE tahun_akademik SET is_active = 0');
    $stmt = $pdo->prepare('UPDATE tahun_akademik SET is_active = 1 WHERE id = ?');
    $stmt->execute([$id]);
}

function setActiveSemester(PDO $pdo, int $id): void
{
    $year = getActiveAcademicYear($pdo);
    if ($year) {
        $stmt = $pdo->prepare('SELECT id FROM semester WHERE id = ? AND academic_year_id = ?');
        $stmt->execute([$id, (int) $year['id']]);
        if (!$stmt->fetch()) {
            throw new InvalidArgumentException('Semester harus berada pada tahun ajaran yang sedang aktif.');
        }
    }

    $pdo->exec('UPDATE semester SET is_active = 0');
    $stmt = $pdo->prepare('UPDATE semester SET is_active = 1 WHERE id = ?');
    $stmt->execute([$id]);
}

function consumeFlash(): ?array
{
    if (!empty($_SESSION['flash_success'])) {
        $msg = (string) $_SESSION['flash_success'];
        unset($_SESSION['flash_success']);

        return ['type' => 'success', 'message' => $msg];
    }
    if (!empty($_SESSION['flash_error'])) {
        $msg = (string) $_SESSION['flash_error'];
        unset($_SESSION['flash_error']);

        return ['type' => 'error', 'message' => $msg];
    }

    return null;
}
