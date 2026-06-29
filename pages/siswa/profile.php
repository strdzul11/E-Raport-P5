<?php
require __DIR__ . '/../../config/config.php';
requireRole(['siswa', 'guru', 'kepala_sekolah', 'admin']);
require_once __DIR__ . '/../../config/school_settings.php';

$role = $_SESSION['user']['role'];

// 1. Determine Student ID
$studentId = null;
$isSiswa = ($role === 'siswa');

if ($isSiswa) {
    $stmt = $pdo->prepare('SELECT id FROM siswa WHERE user_id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user']['id']]);
    $studentId = (int)($stmt->fetchColumn() ?: 0);
} else {
    $studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
}

if (!$studentId) {
    if ($isSiswa) {
        $_SESSION['flash_error'] = t('student_data_not_found');
        header('Location: ' . route('index.php'));
        exit;
    } else {
        // Teacher/admin accessing without ID -> search/select student
        header('Location: ' . route('pages/admin/students.php'));
        exit;
    }
}

// 2. Editing permissions
$canEditPhoto = $isSiswa;
$canEditParent = ($role === 'guru' || $role === 'admin');
$canEditIdentity = ($role === 'admin');

// 3. Handle Form Submissions (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf_or_redirect('pages/siswa/profile.php' . ($isSiswa ? '' : '?student_id=' . $studentId));

    $action = $_POST['action'] ?? '';

    if ($action === 'upload_photo' && $canEditPhoto) {
        if (isset($_FILES['photo_file']) && $_FILES['photo_file']['error'] === UPLOAD_ERR_OK) {
            $file = $_FILES['photo_file'];
            $allowed_types = ['jpg', 'jpeg', 'png'];
            $max_size = 2 * 1024 * 1024; // 2MB

            $errors = validateFileUpload($file, $allowed_types, $max_size);
            if (!empty($errors)) {
                $_SESSION['flash_error'] = implode(' ', $errors);
            } else {
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $uploadDir = dirname(__DIR__) . '/../public/uploads/profile';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0755, true);
                }

                $filename = 'student_' . $studentId . '_' . time() . '.' . $ext;
                $targetPath = $uploadDir . '/' . $filename;
                $relativePath = 'uploads/profile/' . $filename;

                // Center Crop & Resize using GD
                list($srcWidth, $srcHeight, $type) = getimagesize($file['tmp_name']);
                $srcImg = null;
                if ($type === IMAGETYPE_JPEG) {
                    $srcImg = imagecreatefromjpeg($file['tmp_name']);
                } elseif ($type === IMAGETYPE_PNG) {
                    $srcImg = imagecreatefrompng($file['tmp_name']);
                }

                if ($srcImg) {
                    $dstWidth = 200;
                    $dstHeight = 200;
                    $dstImg = imagecreatetruecolor($dstWidth, $dstHeight);

                    // Transparency for PNG
                    if ($type === IMAGETYPE_PNG) {
                        imagealphablending($dstImg, false);
                        imagesavealpha($dstImg, true);
                        $transparent = imagecolorallocatealpha($dstImg, 255, 255, 255, 127);
                        imagefilledrectangle($dstImg, 0, 0, $dstWidth, $dstHeight, $transparent);
                    }

                    $srcRatio = $srcWidth / $srcHeight;
                    $dstRatio = $dstWidth / $dstHeight;

                    if ($srcRatio > $dstRatio) {
                        $newHeight = $srcHeight;
                        $newWidth = $srcHeight * $dstRatio;
                        $srcX = ($srcWidth - $newWidth) / 2;
                        $srcY = 0;
                    } else {
                        $newWidth = $srcWidth;
                        $newHeight = $srcWidth / $dstRatio;
                        $srcX = 0;
                        $srcY = ($srcHeight - $newHeight) / 2;
                    }

                    imagecopyresampled($dstImg, $srcImg, 0, 0, $srcX, $srcY, $dstWidth, $dstHeight, $newWidth, $newHeight);

                    if ($type === IMAGETYPE_JPEG) {
                        imagejpeg($dstImg, $targetPath, 90);
                    } else {
                        imagepng($dstImg, $targetPath);
                    }

                    imagedestroy($srcImg);
                    imagedestroy($dstImg);

                    // Get old photo path to delete
                    $oldPhotoStmt = $pdo->prepare('SELECT foto_profil FROM siswa WHERE id = ?');
                    $oldPhotoStmt->execute([$studentId]);
                    $oldPhoto = $oldPhotoStmt->fetchColumn();
                    if ($oldPhoto) {
                        $oldPathFull = dirname(__DIR__) . '/../public/' . $oldPhoto;
                        if (is_file($oldPathFull)) {
                            @unlink($oldPathFull);
                        }
                    }

                    // Update database
                    $updatePhotoStmt = $pdo->prepare('UPDATE siswa SET foto_profil = ? WHERE id = ?');
                    $updatePhotoStmt->execute([$relativePath, $studentId]);

                    $_SESSION['flash_success'] = t('photo_uploaded_success');
                } else {
                    $_SESSION['flash_error'] = t('photo_invalid_type');
                }
            }
        } else {
            $_SESSION['flash_error'] = t('photo_too_large');
        }
    } elseif ($action === 'update_profile') {
        $dbUpdated = false;

        // 1. Update Identity fields if Admin
        if ($canEditIdentity) {
            $name = trim($_POST['name'] ?? '');
            $nis = trim($_POST['nis'] ?? '');
            $nisn = trim($_POST['nisn'] ?? '');
            $birthPlace = trim($_POST['birth_place'] ?? '');
            $birthDate = trim($_POST['birth_date'] ?? '');
            $gender = trim($_POST['gender'] ?? 'L');
            $religion = trim($_POST['religion'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $status = trim($_POST['status'] ?? 'Aktif');
            $classId = isset($_POST['class_id']) ? (int)$_POST['class_id'] : null;
            $previousSchool = trim($_POST['previous_school'] ?? '');

            if ($name !== '') {
                $stmt = $pdo->prepare('
                    UPDATE siswa SET
                        name = ?, nis = ?, nisn = ?, birth_place = ?, birth_date = ?,
                        gender = ?, religion = ?, address = ?, status = ?, class_id = ?, previous_school = ?
                    WHERE id = ?
                ');
                $stmt->execute([
                    $name, $nis ?: null, $nisn ?: null, $birthPlace ?: null, $birthDate ?: null,
                    $gender, $religion ?: null, $address ?: null, $status, $classId ?: null, $previousSchool ?: null,
                    $studentId
                ]);

                // Also sync name with pengguna table user_id
                $userStmt = $pdo->prepare('SELECT user_id FROM siswa WHERE id = ?');
                $userStmt->execute([$studentId]);
                $userId = $userStmt->fetchColumn();
                if ($userId) {
                    $updateUser = $pdo->prepare('UPDATE pengguna SET name = ? WHERE id = ?');
                    $updateUser->execute([$name, $userId]);
                }

                $dbUpdated = true;
            }
        }

        // 2. Update parent and phone if Guru or Admin
        if ($canEditParent) {
            // Student phone number
            $phone = trim($_POST['phone'] ?? '');
            $updatePhone = $pdo->prepare('UPDATE siswa SET phone = ? WHERE id = ?');
            $updatePhone->execute([$phone ?: null, $studentId]);

            // Parent/guardian info
            $fatherName = trim($_POST['father_name'] ?? '');
            $fatherJob = trim($_POST['father_job'] ?? '');
            $fatherPhone = trim($_POST['father_phone'] ?? '');
            $motherName = trim($_POST['mother_name'] ?? '');
            $motherJob = trim($_POST['mother_job'] ?? '');
            $motherPhone = trim($_POST['mother_phone'] ?? '');
            $guardianName = trim($_POST['guardian_name'] ?? '');
            $guardianJob = trim($_POST['guardian_job'] ?? '');
            $guardianPhone = trim($_POST['guardian_phone'] ?? '');
            $guardianRelation = trim($_POST['guardian_relation'] ?? '');

            // Ensure orang_tua record exists
            $checkOrtu = $pdo->prepare('SELECT id FROM orang_tua WHERE student_id = ?');
            $checkOrtu->execute([$studentId]);
            if ($checkOrtu->fetch()) {
                $stmt = $pdo->prepare('
                    UPDATE orang_tua SET
                        father_name = ?, father_job = ?, father_phone = ?,
                        mother_name = ?, mother_job = ?, mother_phone = ?,
                        guardian_name = ?, guardian_job = ?, guardian_phone = ?, guardian_relation = ?
                    WHERE student_id = ?
                ');
                $stmt->execute([
                    $fatherName ?: null, $fatherJob ?: null, $fatherPhone ?: null,
                    $motherName ?: null, $motherJob ?: null, $motherPhone ?: null,
                    $guardianName ?: null, $guardianJob ?: null, $guardianPhone ?: null, $guardianRelation ?: null,
                    $studentId
                ]);
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO orang_tua (
                        student_id, father_name, father_job, father_phone,
                        mother_name, mother_job, mother_phone,
                        guardian_name, guardian_job, guardian_phone, guardian_relation
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $studentId,
                    $fatherName ?: null, $fatherJob ?: null, $fatherPhone ?: null,
                    $motherName ?: null, $motherJob ?: null, $motherPhone ?: null,
                    $guardianName ?: null, $guardianJob ?: null, $guardianPhone ?: null, $guardianRelation ?: null
                ]);
            }

            // If guardian is used, update class history for SDN origin too if needed
            $dbUpdated = true;
        }

        if ($dbUpdated) {
            $_SESSION['flash_success'] = t('data_saved');
        }
    } elseif ($action === 'add_riwayat_kelas' && $canEditIdentity) {
        $histClass = trim($_POST['hist_class'] ?? '');
        $histYear = trim($_POST['hist_year'] ?? '');
        $histTeacher = trim($_POST['hist_teacher'] ?? '');
        $histScore = isset($_POST['hist_score']) && $_POST['hist_score'] !== '' ? (float)$_POST['hist_score'] : null;

        if ($histClass && $histYear) {
            $stmt = $pdo->prepare('
                INSERT INTO riwayat_kelas (student_id, class_name, academic_year, homeroom_teacher, average_score)
                VALUES (?, ?, ?, ?, ?)
            ');
            $stmt->execute([$studentId, $histClass, $histYear, $histTeacher ?: null, $histScore]);
            $_SESSION['flash_success'] = t('data_saved');
        }
    }

    header('Location: ' . route('pages/siswa/profile.php' . ($isSiswa ? '' : '?student_id=' . $studentId)));
    exit;
}

// 4. Load Student Details
$student = $pdo->prepare('
    SELECT s.*, c.name AS class_name, u.email 
    FROM siswa s 
    LEFT JOIN kelas c ON c.id = s.class_id 
    LEFT JOIN pengguna u ON u.id = s.user_id
    WHERE s.id = ?
    LIMIT 1
');
$student->execute([$studentId]);
$student = $student->fetch();

if (!$student) {
    $_SESSION['flash_error'] = t('student_data_not_found');
    header('Location: ' . route('index.php'));
    exit;
}

// Parent/Guardian data
$parent = $pdo->prepare('SELECT * FROM orang_tua WHERE student_id = ?');
$parent->execute([$studentId]);
$parentData = $parent->fetch() ?: [
    'father_name' => '', 'father_job' => '', 'father_phone' => '',
    'mother_name' => '', 'mother_job' => '', 'mother_phone' => '',
    'guardian_name' => '', 'guardian_job' => '', 'guardian_phone' => '', 'guardian_relation' => ''
];

// 5. Calculate Academic Summary for active semester
$academicPeriod = $pdo->query('
    SELECT ay.id AS year_id, ay.name AS year_name, sem.id AS sem_id, sem.name AS sem_name
    FROM tahun_akademik ay
    JOIN semester sem ON sem.academic_year_id = ay.id
    WHERE ay.is_active = 1 AND sem.is_active = 1
    LIMIT 1
')->fetch();

$averageScore = 0.0;
$belowKkmCount = 0;
$attendanceRate = 100;

if ($academicPeriod) {
    // GPA & KKM
    $gradesStmt = $pdo->prepare('
        SELECT g.final_score, sub.kkm 
        FROM nilai g 
        JOIN mata_pelajaran sub ON sub.id = g.subject_id 
        WHERE g.student_id = ? AND g.academic_year_id = ? AND g.semester_id = ?
    ');
    $gradesStmt->execute([$studentId, $academicPeriod['year_id'], $academicPeriod['sem_id']]);
    $grades = $gradesStmt->fetchAll();

    $totalScore = 0;
    $subjectCount = count($grades);
    foreach ($grades as $g) {
        $score = (int)$g['final_score'];
        $kkm = (int)($g['kkm'] ?? 70);
        $totalScore += $score;
        if ($score < $kkm) {
            $belowKkmCount++;
        }
    }
    $averageScore = $subjectCount > 0 ? round($totalScore / $subjectCount, 1) : 0.0;

    // Attendance
    $attendanceStmt = $pdo->prepare('
        SELECT status, COUNT(*) AS count
        FROM kehadiran 
        WHERE student_id = ? AND academic_year_id = ? AND semester_id = ?
        GROUP BY status
    ');
    $attendanceStmt->execute([$studentId, $academicPeriod['year_id'], $academicPeriod['sem_id']]);
    $attSummary = $attendanceStmt->fetchAll();

    $totalAtt = 0;
    $presentAtt = 0;
    foreach ($attSummary as $a) {
        $count = (int)$a['count'];
        $totalAtt += $count;
        if ($a['status'] === 'hadir') {
            $presentAtt += $count;
        }
    }
    $attendanceRate = $totalAtt > 0 ? round(($presentAtt / $totalAtt) * 100) : 100;
}

// 6. Class History vertical timeline
$historyStmt = $pdo->prepare('SELECT * FROM riwayat_kelas WHERE student_id = ? ORDER BY academic_year DESC, id DESC');
$historyStmt->execute([$studentId]);
$classHistory = $historyStmt->fetchAll();

// If history is empty, fall back to current class and SD origin if available
if (empty($classHistory)) {
    $fallbackHistory = [];
    if (!empty($student['class_name']) && $academicPeriod) {
        $fallbackHistory[] = [
            'class_name' => $student['class_name'],
            'academic_year' => $academicPeriod['year_name'],
            'homeroom_teacher' => 'Wali Kelas',
            'average_score' => $averageScore,
            'previous_school' => null
        ];
    }
    if (!empty($student['previous_school'])) {
        $fallbackHistory[] = [
            'class_name' => 'Kelas VI (SD)',
            'academic_year' => 'Sebelum SMP',
            'homeroom_teacher' => '-',
            'average_score' => null,
            'previous_school' => $student['previous_school']
        ];
    }
    $classHistory = $fallbackHistory;
}

$schoolBranding = SchoolSettings::getBranding($pdo);
$schoolName = $schoolBranding['name'] ?? 'SMP Negeri 1 Contoh';

$photoUrl = !empty($student['foto_profil']) ? route('public/' . $student['foto_profil']) : null;

$title = t('student_profile');
ob_start();
?>

<!-- Outer profile container -->
<div class="space-y-6">

    <!-- 1. HEADER PROFIL CARD -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm flex flex-col md:flex-row items-center gap-6 relative overflow-hidden">
        <!-- Photo/Avatar Container -->
        <div class="relative group select-none flex-shrink-0">
            <?php if ($photoUrl): ?>
                <img src="<?php echo htmlspecialchars($photoUrl); ?>?t=<?php echo time(); ?>" alt="Avatar" class="w-32 h-32 rounded-full object-cover border-4 border-slate-100 dark:border-slate-750 shadow-md">
            <?php else: ?>
                <div class="w-32 h-32 rounded-full bg-blue-100 dark:bg-blue-900/30 text-blue-600 dark:text-blue-400 flex items-center justify-center text-4xl font-bold border-4 border-slate-100 dark:border-slate-750 shadow-md">
                    <?php
                    $initials = '';
                    $parts = explode(' ', $student['name']);
                    foreach (array_slice($parts, 0, 2) as $part) {
                        $initials .= mb_substr($part, 0, 1);
                    }
                    echo htmlspecialchars(mb_strtoupper($initials));
                    ?>
                </div>
            <?php endif; ?>

            <?php if ($canEditPhoto): ?>
                <!-- Hidden Upload Input Form -->
                <form id="photoUploadForm" method="post" enctype="multipart/form-data" class="absolute inset-0 flex items-center justify-center bg-black/50 rounded-full opacity-0 group-hover:opacity-100 transition-opacity duration-200 cursor-pointer">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="upload_photo">
                    <label class="cursor-pointer text-white text-xs font-semibold text-center px-2 flex flex-col items-center">
                        📷 <?php echo t('upload_photo'); ?>
                        <input type="file" name="photo_file" accept="image/png, image/jpeg, image/jpg" class="hidden" onchange="document.getElementById('photoUploadForm').submit();">
                    </label>
                </form>
            <?php endif; ?>
        </div>

        <!-- Details Info -->
        <div class="flex-1 text-center md:text-left space-y-2.5">
            <div>
                <h1 class="text-2xl font-extrabold text-slate-900 dark:text-white font-display"><?php echo htmlspecialchars($student['name']); ?></h1>
                <p class="text-sm text-slate-500 dark:text-slate-400 font-medium"><?php echo htmlspecialchars($schoolName); ?> · T.A. <?php echo htmlspecialchars($academicPeriod['year_name'] ?? '-'); ?></p>
            </div>
            
            <!-- Badges -->
            <div class="flex flex-wrap justify-center md:justify-start gap-2 text-xs font-semibold">
                <span class="px-2.5 py-1 rounded-full bg-emerald-100 dark:bg-emerald-950/30 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-900/30">
                    ● <?php echo htmlspecialchars($student['status'] ?? 'Aktif'); ?>
                </span>
                <span class="px-2.5 py-1 rounded-full bg-blue-100 dark:bg-blue-900/30 text-blue-800 dark:text-blue-300 border border-blue-200 dark:border-blue-900/30">
                    Kelas: <?php echo htmlspecialchars($student['class_name'] ?? '-'); ?>
                </span>
                <span class="px-2.5 py-1 rounded-full bg-slate-100 dark:bg-slate-700/50 text-slate-700 dark:text-slate-300 border border-slate-200/50 dark:border-slate-700">
                    NISN: <?php echo htmlspecialchars($student['nisn'] ?? '-'); ?>
                </span>
            </div>

            <!-- Buttons -->
            <div class="pt-2 flex flex-wrap justify-center md:justify-start gap-3">
                <a href="<?php echo route('pages/siswa/generate_card.php?student_id=' . $studentId); ?>" target="_blank" class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold rounded-xl text-white bg-blue-600 hover:bg-blue-700 transition duration-150 shadow-sm">
                     <?php echo t('digital_student_card'); ?>
                </a>
            </div>
        </div>
    </div>

    <!-- 2. EDIT FORM WRAPPER (Data diri & parents) -->
    <form method="post" class="space-y-6">
        <?php echo CSRFProtection::tokenField(); ?>
        <input type="hidden" name="action" value="update_profile">

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            <!-- LEFT COLUMN: Data diri & Parents -->
            <div class="lg:col-span-2 space-y-6">

                <!-- DATA DIRI -->
                <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-150 dark:border-slate-700 pb-3">
                        <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                            <span>👤</span> Data Diri
                        </h2>
                        <span class="text-xs text-slate-400 font-medium">Read-Only</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">NIS</label>
                            <input name="nis" type="text" value="<?php echo htmlspecialchars($student['nis'] ?? ''); ?>" 
                                   class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditIdentity ? 'pointer-events-none' : ''; ?>" <?php echo !$canEditIdentity ? 'readonly' : ''; ?>>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">NISN</label>
                            <input name="nisn" type="text" value="<?php echo htmlspecialchars($student['nisn'] ?? ''); ?>" 
                                   class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditIdentity ? 'pointer-events-none' : ''; ?>" <?php echo !$canEditIdentity ? 'readonly' : ''; ?>>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">Tempat Lahir</label>
                            <input name="birth_place" type="text" value="<?php echo htmlspecialchars($student['birth_place'] ?? ''); ?>" 
                                   class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditIdentity ? 'pointer-events-none' : ''; ?>" <?php echo !$canEditIdentity ? 'readonly' : ''; ?>>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">Tanggal Lahir</label>
                            <input name="birth_date" type="date" value="<?php echo htmlspecialchars($student['birth_date'] ?? ''); ?>" 
                                   class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditIdentity ? 'pointer-events-none' : ''; ?>" <?php echo !$canEditIdentity ? 'readonly' : ''; ?>>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">Jenis Kelamin</label>
                            <?php if ($canEditIdentity): ?>
                                <select name="gender" class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5">
                                    <option value="L" <?php echo ($student['gender'] ?? 'L') === 'L' ? 'selected' : ''; ?>>Laki-laki</option>
                                    <option value="P" <?php echo ($student['gender'] ?? 'L') === 'P' ? 'selected' : ''; ?>>Perempuan</option>
                                </select>
                            <?php else: ?>
                                <input type="text" value="<?php echo ($student['gender'] ?? 'L') === 'L' ? 'Laki-laki' : 'Perempuan'; ?>" 
                                       class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 pointer-events-none" readonly>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">Agama</label>
                            <input name="religion" type="text" value="<?php echo htmlspecialchars($student['religion'] ?? ''); ?>" 
                                   class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditIdentity ? 'pointer-events-none' : ''; ?>" <?php echo !$canEditIdentity ? 'readonly' : ''; ?>>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">Alamat Lengkap</label>
                            <textarea name="address" rows="2" 
                                      class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditIdentity ? 'pointer-events-none' : ''; ?>" <?php echo !$canEditIdentity ? 'readonly' : ''; ?>><?php echo htmlspecialchars($student['address'] ?? ''); ?></textarea>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-xs font-semibold text-slate-400 dark:text-slate-450 uppercase tracking-wider mb-1">Nomor Telepon Siswa</label>
                            <input name="phone" type="text" value="<?php echo htmlspecialchars($student['phone'] ?? ''); ?>" 
                                   placeholder="Belum ada nomor telepon"
                                   class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500 focus:ring-1 focus:ring-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                        </div>
                    </div>

                    <p class="text-xs text-slate-450 dark:text-slate-500 italic mt-3 flex items-center gap-1.5 select-none">
                        <span>ℹ️</span> <?php echo t('identity_readonly_hint'); ?>
                    </p>
                </div>

                <!-- DATA ORANG TUA / WALI -->
                <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <div class="border-b border-slate-150 dark:border-slate-700 pb-3 flex items-center justify-between">
                        <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100 flex items-center gap-2">
                            <span>👨‍👩‍👦</span> <?php echo t('parent_guardian_info'); ?>
                        </h2>
                    </div>

                    <?php if (!empty($parentData['guardian_name'])): ?>
                        <!-- Wali Card Mode -->
                        <div class="bg-slate-50/50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 rounded-xl p-4.5 space-y-3">
                            <h3 class="font-bold text-sm text-blue-600 dark:text-blue-400 uppercase tracking-wide">Wali (Hubungan: <?php echo htmlspecialchars($parentData['guardian_relation'] ?? '-'); ?>)</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-400 uppercase mb-1">Nama Lengkap</label>
                                    <input name="guardian_name" type="text" value="<?php echo htmlspecialchars($parentData['guardian_name'] ?? ''); ?>" 
                                           class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-400 uppercase mb-1">Hubungan Kekerabatan</label>
                                    <input name="guardian_relation" type="text" value="<?php echo htmlspecialchars($parentData['guardian_relation'] ?? ''); ?>" 
                                           class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-400 uppercase mb-1">Pekerjaan</label>
                                    <input name="guardian_job" type="text" value="<?php echo htmlspecialchars($parentData['guardian_job'] ?? ''); ?>" 
                                           class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-400 uppercase mb-1">Nomor HP</label>
                                    <input name="guardian_phone" type="text" value="<?php echo htmlspecialchars($parentData['guardian_phone'] ?? ''); ?>" 
                                           class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2.5 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <!-- Ayah & Ibu Grid Mode -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <!-- Ayah Card -->
                            <div class="bg-slate-50/50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 rounded-xl p-4.5 space-y-3">
                                <h3 class="font-bold text-sm text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                    👴 <?php echo t('father_name'); ?>
                                </h3>
                                <div class="space-y-2.5">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Nama Lengkap</label>
                                        <input name="father_name" type="text" value="<?php echo htmlspecialchars($parentData['father_name'] ?? ''); ?>" 
                                               class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Pekerjaan</label>
                                        <input name="father_job" type="text" value="<?php echo htmlspecialchars($parentData['father_job'] ?? ''); ?>" 
                                               class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Nomor HP</label>
                                        <input name="father_phone" type="text" value="<?php echo htmlspecialchars($parentData['father_phone'] ?? ''); ?>" 
                                               class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                    </div>
                                </div>
                            </div>

                            <!-- Ibu Card -->
                            <div class="bg-slate-50/50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 rounded-xl p-4.5 space-y-3">
                                <h3 class="font-bold text-sm text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                    👵 <?php echo t('mother_name'); ?>
                                </h3>
                                <div class="space-y-2.5">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Nama Lengkap</label>
                                        <input name="mother_name" type="text" value="<?php echo htmlspecialchars($parentData['mother_name'] ?? ''); ?>" 
                                               class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Pekerjaan</label>
                                        <input name="mother_job" type="text" value="<?php echo htmlspecialchars($parentData['mother_job'] ?? ''); ?>" 
                                               class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wide">Nomor HP</label>
                                        <input name="mother_phone" type="text" value="<?php echo htmlspecialchars($parentData['mother_phone'] ?? ''); ?>" 
                                               class="w-full text-sm font-semibold text-slate-800 dark:text-slate-100 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 <?php echo !$canEditParent ? 'pointer-events-none' : 'focus:border-blue-500'; ?>" <?php echo !$canEditParent ? 'readonly' : ''; ?>>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Editable Section for Wali explicitly if Admin/Guru wants to switch/add wali -->
                    <?php if ($canEditParent && empty($parentData['guardian_name'])): ?>
                        <details class="group rounded-xl border border-slate-200 dark:border-slate-700 p-3 mt-3">
                            <summary class="list-none cursor-pointer flex items-center justify-between font-semibold text-xs text-slate-500">
                                ➕ Hubungkan Wali (Jika orang tua berhalangan/bukan kandung)
                                <span class="group-open:rotate-180 transition-transform">▾</span>
                            </summary>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-3 pt-3 border-t border-slate-100 dark:border-slate-700">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-450 uppercase mb-1">Nama Wali</label>
                                    <input name="guardian_name" type="text" placeholder="Nama wali jika ada" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-450 uppercase mb-1">Hubungan Kekerabatan</label>
                                    <input name="guardian_relation" type="text" placeholder="misal: Paman, Kakak" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-450 uppercase mb-1">Pekerjaan</label>
                                    <input name="guardian_job" type="text" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-450 uppercase mb-1">Nomor HP Wali</label>
                                    <input name="guardian_phone" type="text" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2">
                                </div>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>

            </div>

            <!-- RIGHT COLUMN: Academic stats & Class History -->
            <div class="space-y-6">

                <!-- RINGKASAN AKADEMIK -->
                <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100 border-b border-slate-150 dark:border-slate-700 pb-3">
                        📊 <?php echo t('academic_summary_semester'); ?>
                    </h2>
                    
                    <div class="space-y-3.5">
                        <!-- Stat Card: Rata-rata nilai -->
                        <a href="<?php echo route('pages/siswa/grade_details.php' . ($isSiswa ? '' : '?student_id=' . $studentId)); ?>" class="block p-4 bg-slate-50/50 dark:bg-slate-900/40 hover:bg-slate-100/50 dark:hover:bg-slate-900/80 border border-slate-200/50 dark:border-slate-700 rounded-xl transition duration-150 group">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-400 dark:text-slate-450 uppercase tracking-wide">Rata-rata Nilai</span>
                                <span class="text-sm font-bold text-blue-600 dark:text-blue-400 group-hover:translate-x-0.5 transition-transform">→</span>
                            </div>
                            <p class="text-3xl font-extrabold text-blue-600 dark:text-blue-400 mt-1.5"><?php echo $averageScore; ?></p>
                        </a>

                        <!-- Stat Card: Kehadiran -->
                        <a href="<?php echo route('pages/siswa/attendance_history.php' . ($isSiswa ? '' : '?student_id=' . $studentId)); ?>" class="block p-4 bg-slate-50/50 dark:bg-slate-900/40 hover:bg-slate-100/50 dark:hover:bg-slate-900/80 border border-slate-200/50 dark:border-slate-700 rounded-xl transition duration-150 group">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-slate-400 dark:text-slate-450 uppercase tracking-wide">Kehadiran</span>
                                <span class="text-sm font-bold text-emerald-600 dark:text-emerald-400 group-hover:translate-x-0.5 transition-transform">→</span>
                            </div>
                            <p class="text-3xl font-extrabold text-emerald-600 dark:text-emerald-400 mt-1.5"><?php echo $attendanceRate; ?>%</p>
                        </a>

                        <!-- Stat Card: Di bawah KKM -->
                        <div class="p-4 bg-slate-50/50 dark:bg-slate-900/40 border border-slate-200/50 dark:border-slate-700 rounded-xl">
                            <span class="text-xs font-bold text-slate-400 dark:text-slate-450 uppercase tracking-wide">Di Bawah KKM</span>
                            <p class="text-3xl font-extrabold <?php echo $belowKkmCount > 0 ? 'text-amber-500' : 'text-slate-750 dark:text-slate-300'; ?> mt-1.5"><?php echo $belowKkmCount; ?></p>
                        </div>
                    </div>
                </div>

                <!-- RIWAYAT KELAS TIMELINE -->
                <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-2xl p-6 shadow-sm space-y-4">
                    <h2 class="text-lg font-bold text-slate-800 dark:text-slate-100 border-b border-slate-150 dark:border-slate-700 pb-3 flex items-center justify-between">
                        <span>⌛</span> <?php echo t('class_history'); ?>
                        <?php if ($canEditIdentity): ?>
                            <button type="button" onclick="showAddHistoryModal()" class="text-xs text-blue-600 hover:underline">➕ Tambah</button>
                        <?php endif; ?>
                    </h2>

                    <!-- Vertical Timeline -->
                    <div class="relative pl-5 space-y-6 before:absolute before:left-1.5 before:top-2 before:bottom-2 before:w-0.5 before:bg-slate-200 dark:before:bg-slate-700">
                        <?php foreach ($classHistory as $hist): ?>
                            <div class="relative group">
                                <!-- Bullet point -->
                                <span class="absolute -left-5 top-1.5 h-3 w-3 rounded-full bg-blue-500 ring-4 ring-white dark:ring-slate-800 transition duration-200"></span>
                                
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-semibold text-slate-400 dark:text-slate-500"><?php echo htmlspecialchars($hist['academic_year']); ?></span>
                                        <?php if ($hist['average_score']): ?>
                                            <span class="text-xs font-bold text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30 px-1.5 py-0.5 rounded"><?php echo $hist['average_score']; ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h4 class="font-bold text-sm text-slate-850 dark:text-slate-200"><?php echo htmlspecialchars($hist['class_name']); ?></h4>
                                    <p class="text-xs text-slate-500 dark:text-slate-450">Wali kelas: <?php echo htmlspecialchars($hist['homeroom_teacher'] ?? '-'); ?></p>

                                    <?php if ($hist['previous_school']): ?>
                                        <div class="mt-1 text-[11px] bg-slate-50 dark:bg-slate-900 text-slate-500 p-1.5 rounded border border-slate-100 dark:border-slate-800 font-medium">
                                            🏫 <?php echo t('first_class_origin'); ?>: <?php echo htmlspecialchars($hist['previous_school']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

            </div>

        </div>

        <!-- SAVE BUTTONS -->
        <?php if ($canEditParent || $canEditIdentity): ?>
            <div class="flex items-center gap-3 justify-end pt-4 border-t border-slate-200 dark:border-slate-700">
                <button type="submit" class="px-5 py-2.5 rounded-xl font-semibold text-sm bg-blue-600 hover:bg-blue-700 text-white shadow transition">
                    💾 Simpan Perubahan Profil
                </button>
            </div>
        <?php endif; ?>
    </form>

</div>

<?php if ($canEditIdentity): ?>
    <!-- Modal to Add Class History (for Admin) -->
    <div id="addHistoryModal" class="fixed inset-0 bg-black bg-opacity-50 hidden z-50">
        <div class="flex items-center justify-center min-h-screen p-4">
            <div class="bg-white dark:bg-slate-800 rounded-2xl p-6 w-full max-w-sm border border-slate-200 dark:border-slate-700 space-y-4">
                <h3 class="text-lg font-bold text-slate-900 dark:text-slate-100">Tambah Riwayat Kelas</h3>
                <form method="post" action="<?php echo route('pages/siswa/profile.php?student_id=' . $studentId); ?>">
                    <?php echo CSRFProtection::tokenField(); ?>
                    <input type="hidden" name="action" value="add_riwayat_kelas">
                    <div class="space-y-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Nama Kelas</label>
                            <input name="hist_class" type="text" placeholder="misal: Kelas VII A" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2" required>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Tahun Ajaran</label>
                            <input name="hist_year" type="text" placeholder="misal: 2024/2025" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2" required>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Wali Kelas</label>
                            <input name="hist_teacher" type="text" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-500 mb-1">Rata-rata Nilai</label>
                            <input name="hist_score" type="number" step="0.1" min="0" max="100" class="w-full text-sm bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2">
                        </div>
                    </div>
                    <div class="flex gap-2 mt-4.5 justify-end">
                        <button type="button" onclick="closeAddHistoryModal()" class="px-3.5 py-2 bg-gray-100 dark:bg-slate-700 text-slate-700 dark:text-slate-350 rounded-xl text-sm font-semibold">Batal</button>
                        <button type="submit" class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-semibold">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
    function showAddHistoryModal() {
        document.getElementById('addHistoryModal').classList.remove('hidden');
    }
    function closeAddHistoryModal() {
        document.getElementById('addHistoryModal').classList.add('hidden');
    }
    </script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/../../templates/layout.php';
?>
