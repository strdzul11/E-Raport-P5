<?php
// Notification System
class NotificationSystem {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Create notification table if not exists
     */
    public function createNotificationTable(): void {
        $sql = "
        CREATE TABLE IF NOT EXISTS notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            type ENUM('info', 'success', 'warning', 'error') DEFAULT 'info',
            is_read TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            read_at TIMESTAMP NULL,
            CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES pengguna(id) ON DELETE CASCADE
        )";
        
        $this->pdo->exec($sql);
    }
    
    /**
     * Send notification to user
     */
    public function sendNotification(int $user_id, string $title, string $message, string $type = 'info'): bool {
        try {
            $stmt = $this->pdo->prepare('
                INSERT INTO notifications (user_id, title, message, type) 
                VALUES (?, ?, ?, ?)
            ');
            return $stmt->execute([$user_id, $title, $message, $type]);
        } catch (Exception $e) {
            error_log('Notification error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Send notification to multiple users
     */
    public function sendBulkNotification(array $user_ids, string $title, string $message, string $type = 'info'): int {
        $sent = 0;
        foreach ($user_ids as $user_id) {
            if ($this->sendNotification($user_id, $title, $message, $type)) {
                $sent++;
            }
        }
        return $sent;
    }
    
    /**
     * Send notification to all users with specific role
     */
    public function sendRoleNotification(string $role, string $title, string $message, string $type = 'info'): int {
        $stmt = $this->pdo->prepare('SELECT id FROM pengguna WHERE role = ?');
        $stmt->execute([$role]);
        $user_ids = array_column($stmt->fetchAll(), 'id');
        
        return $this->sendBulkNotification($user_ids, $title, $message, $type);
    }
    
    /**
     * Get user notifications
     */
    public function getUserNotifications(int $user_id, int $limit = 50): array {
        $stmt = $this->pdo->prepare('
            SELECT * FROM notifications 
            WHERE user_id = ? 
            ORDER BY created_at DESC 
            LIMIT ?
        ');
        $stmt->execute([$user_id, $limit]);
        return $stmt->fetchAll();
    }
    
    /**
     * Get unread notifications count
     */
    public function getUnreadCount(int $user_id): int {
        $stmt = $this->pdo->prepare('
            SELECT COUNT(*) FROM notifications 
            WHERE user_id = ? AND is_read = 0
        ');
        $stmt->execute([$user_id]);
        return (int)$stmt->fetchColumn();
    }
    
    /**
     * Mark notification as read
     */
    public function markAsRead(int $notification_id, int $user_id): bool {
        $stmt = $this->pdo->prepare('
            UPDATE notifications 
            SET is_read = 1, read_at = NOW() 
            WHERE id = ? AND user_id = ?
        ');
        return $stmt->execute([$notification_id, $user_id]);
    }
    
    /**
     * Mark all notifications as read
     */
    public function markAllAsRead(int $user_id): bool {
        $stmt = $this->pdo->prepare('
            UPDATE notifications 
            SET is_read = 1, read_at = NOW() 
            WHERE user_id = ? AND is_read = 0
        ');
        return $stmt->execute([$user_id]);
    }
    
    /**
     * Delete old notifications (older than 30 days)
     */
    public function cleanupOldNotifications(): int {
        $stmt = $this->pdo->prepare('
            DELETE FROM notifications 
            WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)
        ');
        $stmt->execute();
        return $stmt->rowCount();
    }
    
    /**
     * Send grade notification
     */
    public function sendGradeNotification(int $student_id, string $subject_name, int $score): void {
        // Get student's user_id
        $stmt = $this->pdo->prepare('SELECT user_id FROM students WHERE id = ?');
        $stmt->execute([$student_id]);
        $student = $stmt->fetch();
        
        if ($student && $student['user_id']) {
            $title = t('new_grade_notification');
            $message = t('grade_notification_message', [
                'subject' => $subject_name,
                'score' => $score
            ]);
            
            $this->sendNotification($student['user_id'], $title, $message, 'info');
        }
    }
    
    /**
     * Send attendance notification
     */
    public function sendAttendanceNotification(int $student_id, string $status): void {
        // Get student's user_id
        $stmt = $this->pdo->prepare('SELECT user_id FROM siswa WHERE id = ?');
        $stmt->execute([$student_id]);
        $student = $stmt->fetch();
        
        if ($student && $student['user_id']) {
            $title = t('attendance_notification');
            $message = t('attendance_notification_message', [
                'status' => t($status)
            ]);
            
            $type = $status === 'alfa' ? 'warning' : 'info';
            $this->sendNotification($student['user_id'], $title, $message, $type);
        }
    }
    
    /**
     * Send system notification
     */
    public function sendSystemNotification(string $title, string $message, string $type = 'info'): void {
        $this->sendRoleNotification('admin', $title, $message, $type);
    }
}

// Bulk Import System
class BulkImportSystem {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Import students from CSV
     */
    public function importStudentsFromCSV(string $filepath): array {
        $results = [
            'success' => 0,
            'errors' => [],
            'total' => 0
        ];
        
        if (!file_exists($filepath)) {
            $results['errors'][] = t('file_not_found');
            return $results;
        }
        
        $file = fopen($filepath, 'r');
        if (!$file) {
            $results['errors'][] = t('cannot_open_file');
            return $results;
        }
        
        // Skip header row
        fgetcsv($file);
        
        while (($row = fgetcsv($file)) !== false) {
            $results['total']++;
            
            try {
                // Expected format: name, email, class_name, password
                if (count($row) < 4) {
                    $results['errors'][] = t('invalid_row_format', ['row' => $results['total']]);
                    continue;
                }
                
                $name = trim($row[0]);
                $email = trim($row[1]);
                $class_name = trim($row[2]);
                $password = trim($row[3]);
                
                // Validate data
                if (empty($name) || empty($email) || empty($password)) {
                    $results['errors'][] = t('missing_required_fields', ['row' => $results['total']]);
                    continue;
                }
                
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $results['errors'][] = t('invalid_email_format', ['row' => $results['total']]);
                    continue;
                }
                
                // Check if email already exists
                $stmt = $this->pdo->prepare('SELECT id FROM pengguna WHERE email = ?');
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $results['errors'][] = t('email_already_exists', ['email' => $email]);
                    continue;
                }
                
                // Get class_id
                $stmt = $this->pdo->prepare('SELECT id FROM kelas WHERE name = ?');
                $stmt->execute([$class_name]);
                $class = $stmt->fetch();
                $class_id = $class ? $class['id'] : null;
                
                // Create user
                $this->pdo->beginTransaction();
                
                $stmt = $this->pdo->prepare('
                    INSERT INTO pengguna (name, email, password_hash, role) 
                    VALUES (?, ?, ?, ?)
                ');
                $password_hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt->execute([$name, $email, $password_hash, 'siswa']);
                $user_id = $this->pdo->lastInsertId();
                
                // Create student record
                $stmt = $this->pdo->prepare('
                    INSERT INTO siswa (user_id, name, class_id) 
                    VALUES (?, ?, ?)
                ');
                $stmt->execute([$user_id, $name, $class_id]);
                
                $this->pdo->commit();
                $results['success']++;
                
            } catch (Exception $e) {
                $this->pdo->rollBack();
                $results['errors'][] = t('import_error', ['row' => $results['total'], 'error' => $e->getMessage()]);
            }
        }
        
        fclose($file);
        return $results;
    }
    
    /**
     * Import grades from CSV
     */
    public function importGradesFromCSV(string $filepath, int $academic_year_id, int $semester_id): array {
        $results = [
            'success' => 0,
            'errors' => [],
            'total' => 0
        ];
        
        if (!file_exists($filepath)) {
            $results['errors'][] = t('file_not_found');
            return $results;
        }
        
        $file = fopen($filepath, 'r');
        if (!$file) {
            $results['errors'][] = t('cannot_open_file');
            return $results;
        }
        
        // Skip header row
        fgetcsv($file);
        
        while (($row = fgetcsv($file)) !== false) {
            $results['total']++;
            
            try {
                // Expected format: student_name, subject_name, uh, pts, pas, final_score
                if (count($row) < 6) {
                    $results['errors'][] = t('invalid_row_format', ['row' => $results['total']]);
                    continue;
                }
                
                $student_name = trim($row[0]);
                $subject_name = trim($row[1]);
                $uh = (int)$row[2];
                $pts = (int)$row[3];
                $pas = (int)$row[4];
                $final_score = (int)$row[5];
                
                // Get student_id
                $stmt = $this->pdo->prepare('SELECT id FROM siswa WHERE name = ?');
                $stmt->execute([$student_name]);
                $student = $stmt->fetch();
                if (!$student) {
                    $results['errors'][] = t('student_not_found', ['name' => $student_name]);
                    continue;
                }
                
                // Get subject_id
                $stmt = $this->pdo->prepare('SELECT id FROM mata_pelajaran WHERE name = ?');
                $stmt->execute([$subject_name]);
                $subject = $stmt->fetch();
                if (!$subject) {
                    $results['errors'][] = t('subject_not_found', ['name' => $subject_name]);
                    continue;
                }
                
                $this->pdo->beginTransaction();
                
                // Insert grade components
                $stmt = $this->pdo->prepare('
                    INSERT INTO komponen_nilai (student_id, subject_id, academic_year_id, semester_id, uh, pts, pas)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE uh = VALUES(uh), pts = VALUES(pts), pas = VALUES(pas)
                ');
                $stmt->execute([$student['id'], $subject['id'], $academic_year_id, $semester_id, $uh, $pts, $pas]);
                
                // Insert final grade
                $stmt = $this->pdo->prepare('
                    INSERT INTO nilai (student_id, subject_id, academic_year_id, semester_id, final_score, teacher_id)
                    VALUES (?, ?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE final_score = VALUES(final_score)
                ');
                $stmt->execute([$student['id'], $subject['id'], $academic_year_id, $semester_id, $final_score]);
                
                $this->pdo->commit();
                $results['success']++;
                
            } catch (Exception $e) {
                $this->pdo->rollBack();
                $results['errors'][] = t('import_error', ['row' => $results['total'], 'error' => $e->getMessage()]);
            }
        }
        
        fclose($file);
        return $results;
    }
}

// Data Validation System
class DataValidationSystem {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Validate all data consistency
     */
    public function validateDataConsistency(): array {
        $issues = [];
        
        // Check orphaned students
        $stmt = $this->pdo->query('
            SELECT s.id, s.name 
            FROM siswa s 
            LEFT JOIN pengguna u ON u.id = s.user_id 
            WHERE u.id IS NULL
        ');
        $orphaned_students = $stmt->fetchAll();
        if (!empty($orphaned_students)) {
            $issues[] = [
                'type' => 'orphaned_students',
                'message' => t('orphaned_students_found'),
                'count' => count($orphaned_students),
                'data' => $orphaned_students
            ];
        }
        
        // Check students without class
        $stmt = $this->pdo->query('
            SELECT s.id, s.name 
            FROM siswa s 
            WHERE s.class_id IS NULL
        ');
        $students_without_class = $stmt->fetchAll();
        if (!empty($students_without_class)) {
            $issues[] = [
                'type' => 'students_without_class',
                'message' => t('students_without_class'),
                'count' => count($students_without_class),
                'data' => $students_without_class
            ];
        }
        
        // Check grades without components
        $stmt = $this->pdo->query('
            SELECT g.student_id, g.subject_id, s.name as student_name, sub.name as subject_name
            FROM nilai g
            LEFT JOIN siswa s ON s.id = g.student_id
            LEFT JOIN mata_pelajaran sub ON sub.id = g.subject_id
            LEFT JOIN komponen_nilai gc ON gc.student_id = g.student_id AND gc.subject_id = g.subject_id
            WHERE gc.student_id IS NULL
        ');
        $grades_without_components = $stmt->fetchAll();
        if (!empty($grades_without_components)) {
            $issues[] = [
                'type' => 'grades_without_components',
                'message' => t('grades_without_components'),
                'count' => count($grades_without_components),
                'data' => $grades_without_components
            ];
        }
        
        return $issues;
    }
    
    /**
     * Fix common data issues
     */
    public function fixDataIssues(): array {
        $fixed = [];
        
        // Fix orphaned students by creating user records
        $stmt = $this->pdo->query('
            SELECT s.id, s.name 
            FROM siswa s 
            LEFT JOIN pengguna u ON u.id = s.user_id 
            WHERE u.id IS NULL
        ');
        $orphaned_students = $stmt->fetchAll();
        
        foreach ($orphaned_students as $student) {
            try {
                $this->pdo->beginTransaction();
                
                $stmt = $this->pdo->prepare('
                    INSERT INTO pengguna (name, email, password_hash, role) 
                    VALUES (?, ?, ?, ?)
                ');
                $email = 'student' . $student['id'] . '@example.com';
                $password_hash = password_hash('password123', PASSWORD_BCRYPT);
                $stmt->execute([$student['name'], $email, $password_hash, 'siswa']);
                $user_id = $this->pdo->lastInsertId();
                
                $stmt = $this->pdo->prepare('UPDATE siswa SET user_id = ? WHERE id = ?');
                $stmt->execute([$user_id, $student['id']]);
                
                $this->pdo->commit();
                $fixed[] = t('fixed_orphaned_student', ['name' => $student['name']]);
                
            } catch (Exception $e) {
                $this->pdo->rollBack();
                $fixed[] = t('failed_to_fix_student', ['name' => $student['name'], 'error' => $e->getMessage()]);
            }
        }
        
        return $fixed;
    }
}
?>
