<?php
// Advanced Dashboard Analytics System
class DashboardAnalytics {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Get comprehensive dashboard statistics
     */
    public function getDashboardStats(string $grade = ''): array {
        return [
            'overview' => $this->getOverviewStats($grade),
            'academic_performance' => $this->getAcademicPerformance($grade),
            'attendance_trends' => $this->getAttendanceTrends($grade),
            'grade_distribution' => $this->getGradeDistribution($grade),
            'student_progress' => $this->getStudentProgress($grade),
            'teacher_performance' => $this->getTeacherPerformance($grade),
            'class_comparison' => $this->getClassComparison($grade)
        ];
    }
    
    /**
     * Get overview statistics
     */
    private function getOverviewStats(string $grade = ''): array {
        $stats = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Total counts
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM siswa s JOIN kelas c ON c.id = s.class_id WHERE c.name LIKE ?');
            $stmt->execute([$gradeLike]);
            $stats['total_students'] = $stmt->fetchColumn();

            $stmt = $this->pdo->prepare('SELECT COUNT(DISTINCT ta.teacher_id) FROM penugasan_guru ta JOIN kelas c ON c.id = ta.class_id WHERE c.name LIKE ?');
            $stmt->execute([$gradeLike]);
            $stats['total_teachers'] = $stmt->fetchColumn();

            $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM kelas WHERE name LIKE ?');
            $stmt->execute([$gradeLike]);
            $stats['total_classes'] = $stmt->fetchColumn();
        } else {
            $stats['total_students'] = $this->pdo->query('SELECT COUNT(*) FROM siswa')->fetchColumn();
            $stats['total_teachers'] = $this->pdo->query("SELECT COUNT(*) FROM pengguna WHERE role='guru'")->fetchColumn();
            $stats['total_classes'] = $this->pdo->query('SELECT COUNT(*) FROM kelas')->fetchColumn();
        }
        $stats['total_subjects'] = $this->pdo->query('SELECT COUNT(*) FROM mata_pelajaran')->fetchColumn();
        
        // Active academic year
        $activeYear = $this->pdo->query('SELECT * FROM tahun_akademik WHERE is_active = 1 LIMIT 1')->fetch();
        $stats['active_academic_year'] = $activeYear ? $activeYear['name'] : 'N/A';
        
        // Recent activity
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT COUNT(*) FROM nilai g 
                JOIN siswa s ON s.id = g.student_id 
                JOIN kelas c ON c.id = s.class_id 
                WHERE g.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND c.name LIKE ?
            ');
            $stmt->execute([$gradeLike]);
            $stats['recent_grades'] = $stmt->fetchColumn();

            $stmt = $this->pdo->prepare('
                SELECT COUNT(*) FROM kehadiran a 
                JOIN siswa s ON s.id = a.student_id 
                JOIN kelas c ON c.id = s.class_id 
                WHERE a.date >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND c.name LIKE ?
            ');
            $stmt->execute([$gradeLike]);
            $stats['recent_attendance'] = $stmt->fetchColumn();
        } else {
            $stats['recent_grades'] = $this->pdo->query('SELECT COUNT(*) FROM nilai WHERE updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();
            $stats['recent_attendance'] = $this->pdo->query('SELECT COUNT(*) FROM kehadiran WHERE date >= DATE_SUB(NOW(), INTERVAL 7 DAY)')->fetchColumn();
        }
        
        return $stats;
    }
    
    /**
     * Get academic performance metrics
     */
    private function getAcademicPerformance(string $grade = ''): array {
        $performance = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Average grades by subject
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT s.name as subject_name, AVG(g.final_score) as avg_score, COUNT(g.final_score) as grade_count
                FROM mata_pelajaran s
                LEFT JOIN nilai g ON g.subject_id = s.id AND g.student_id IN (
                    SELECT id FROM siswa WHERE class_id IN (SELECT id FROM kelas WHERE name LIKE ?)
                )
                GROUP BY s.id, s.name
                ORDER BY avg_score DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT s.name as subject_name, AVG(g.final_score) as avg_score, COUNT(g.final_score) as grade_count
                FROM mata_pelajaran s
                LEFT JOIN nilai g ON g.subject_id = s.id
                GROUP BY s.id, s.name
                ORDER BY avg_score DESC
            ');
        }
        $performance['subject_averages'] = $stmt->fetchAll();
        
        // Grade distribution
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    CASE 
                        WHEN g.final_score >= 90 THEN "A (90-100)"
                        WHEN g.final_score >= 80 THEN "B (80-89)"
                        WHEN g.final_score >= 70 THEN "C (70-79)"
                        WHEN g.final_score >= 60 THEN "D (60-69)"
                        ELSE "E (< 60)"
                    END as grade_range,
                    COUNT(*) as count
                FROM nilai g
                JOIN siswa s ON s.id = g.student_id
                JOIN kelas c ON c.id = s.class_id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY grade_range
                ORDER BY 
                    CASE 
                        WHEN g.final_score >= 90 THEN 1
                        WHEN g.final_score >= 80 THEN 2
                        WHEN g.final_score >= 70 THEN 3
                        WHEN g.final_score >= 60 THEN 4
                        ELSE 5
                    END
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    CASE 
                        WHEN final_score >= 90 THEN "A (90-100)"
                        WHEN final_score >= 80 THEN "B (80-89)"
                        WHEN final_score >= 70 THEN "C (70-79)"
                        WHEN final_score >= 60 THEN "D (60-69)"
                        ELSE "E (< 60)"
                    END as grade_range,
                    COUNT(*) as count
                FROM nilai 
                WHERE final_score IS NOT NULL
                GROUP BY grade_range
                ORDER BY 
                    CASE 
                        WHEN final_score >= 90 THEN 1
                        WHEN final_score >= 80 THEN 2
                        WHEN final_score >= 70 THEN 3
                        WHEN final_score >= 60 THEN 4
                        ELSE 5
                    END
            ');
        }
        $performance['grade_distribution'] = $stmt->fetchAll();
        
        // Top performing students
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT s.name, AVG(g.final_score) as avg_score, COUNT(g.final_score) as subject_count
                FROM siswa s
                JOIN nilai g ON g.student_id = s.id
                JOIN kelas c ON c.id = s.class_id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY s.id, s.name
                HAVING subject_count >= 3
                ORDER BY avg_score DESC
                LIMIT 10
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT s.name, AVG(g.final_score) as avg_score, COUNT(g.final_score) as subject_count
                FROM siswa s
                JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY s.id, s.name
                HAVING subject_count >= 3
                ORDER BY avg_score DESC
                LIMIT 10
            ');
        }
        $performance['top_students'] = $stmt->fetchAll();
        
        return $performance;
    }
    
    /**
     * Get attendance trends
     */
    private function getAttendanceTrends(string $grade = ''): array {
        $trends = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Monthly attendance summary
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    DATE_FORMAT(a.date, "%Y-%m") as month,
                    COUNT(*) as total_days,
                    SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) as present,
                    SUM(CASE WHEN a.status = "izin" THEN 1 ELSE 0 END) as permission,
                    SUM(CASE WHEN a.status = "sakit" THEN 1 ELSE 0 END) as sick,
                    SUM(CASE WHEN a.status = "alfa" THEN 1 ELSE 0 END) as absent
                FROM kehadiran a
                JOIN siswa s ON s.id = a.student_id
                JOIN kelas c ON c.id = s.class_id
                WHERE a.date >= DATE_SUB(NOW(), INTERVAL 6 MONTH) AND c.name LIKE ?
                GROUP BY DATE_FORMAT(a.date, "%Y-%m")
                ORDER BY month DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    DATE_FORMAT(date, "%Y-%m") as month,
                    COUNT(*) as total_days,
                    SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) as present,
                    SUM(CASE WHEN status = "izin" THEN 1 ELSE 0 END) as permission,
                    SUM(CASE WHEN status = "sakit" THEN 1 ELSE 0 END) as sick,
                    SUM(CASE WHEN status = "alfa" THEN 1 ELSE 0 END) as absent
                FROM kehadiran 
                WHERE date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
                GROUP BY DATE_FORMAT(date, "%Y-%m")
                ORDER BY month DESC
            ');
        }
        $trends['monthly_summary'] = $stmt->fetchAll();
        
        // Attendance rate by class
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    c.name as class_name,
                    COUNT(a.student_id) as total_records,
                    SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) as present_count,
                    CASE 
                        WHEN COUNT(a.student_id) > 0 
                        THEN ROUND((SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) / COUNT(a.student_id)) * 100, 2)
                        ELSE 0
                    END as attendance_rate
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN kehadiran a ON a.student_id = s.id AND a.date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                WHERE c.name LIKE ?
                GROUP BY c.id, c.name
                HAVING COUNT(a.student_id) > 0
                ORDER BY attendance_rate DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    c.name as class_name,
                    COUNT(a.student_id) as total_records,
                    SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) as present_count,
                    CASE 
                        WHEN COUNT(a.student_id) > 0 
                        THEN ROUND((SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) / COUNT(a.student_id)) * 100, 2)
                        ELSE 0
                    END as attendance_rate
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN kehadiran a ON a.student_id = s.id AND a.date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY c.id, c.name
                HAVING COUNT(a.student_id) > 0
                ORDER BY attendance_rate DESC
            ');
        }
        $trends['class_attendance'] = $stmt->fetchAll();
        
        // Daily attendance trend (last 30 days)
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    a.date,
                    COUNT(*) as total_students,
                    SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) as present,
                    ROUND((SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) as attendance_rate
                FROM kehadiran a
                JOIN siswa s ON s.id = a.student_id
                JOIN kelas c ON c.id = s.class_id
                WHERE a.date >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND c.name LIKE ?
                GROUP BY a.date
                ORDER BY a.date DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    date,
                    COUNT(*) as total_students,
                    SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) as present,
                    ROUND((SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) as attendance_rate
                FROM kehadiran 
                WHERE date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY date
                ORDER BY date DESC
            ');
        }
        $trends['daily_trend'] = $stmt->fetchAll();
        
        return $trends;
    }
    
    /**
     * Get grade distribution analysis
     */
    private function getGradeDistribution(string $grade = ''): array {
        $distribution = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Grade distribution by class
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    c.name as class_name,
                    AVG(g.final_score) as avg_score,
                    MIN(g.final_score) as min_score,
                    MAX(g.final_score) as max_score,
                    COUNT(g.final_score) as grade_count,
                    SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) as passing_count,
                    ROUND((SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) / COUNT(g.final_score)) * 100, 2) as passing_rate
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY c.id, c.name
                ORDER BY avg_score DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    c.name as class_name,
                    AVG(g.final_score) as avg_score,
                    MIN(g.final_score) as min_score,
                    MAX(g.final_score) as max_score,
                    COUNT(g.final_score) as grade_count,
                    SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) as passing_count,
                    ROUND((SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) / COUNT(g.final_score)) * 100, 2) as passing_rate
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY c.id, c.name
                ORDER BY avg_score DESC
            ');
        }
        $distribution['class_performance'] = $stmt->fetchAll();
        
        // Subject difficulty analysis
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    s.name as subject_name,
                    AVG(g.final_score) as avg_score,
                    COUNT(g.final_score) as grade_count,
                    SUM(CASE WHEN g.final_score < 60 THEN 1 ELSE 0 END) as failing_count,
                    ROUND((SUM(CASE WHEN g.final_score < 60 THEN 1 ELSE 0 END) / COUNT(g.final_score)) * 100, 2) as failure_rate
                FROM mata_pelajaran s
                LEFT JOIN nilai g ON g.subject_id = s.id
                LEFT JOIN siswa st ON st.id = g.student_id
                LEFT JOIN kelas c ON c.id = st.class_id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY s.id, s.name
                ORDER BY failure_rate DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    s.name as subject_name,
                    AVG(g.final_score) as avg_score,
                    COUNT(g.final_score) as grade_count,
                    SUM(CASE WHEN g.final_score < 60 THEN 1 ELSE 0 END) as failing_count,
                    ROUND((SUM(CASE WHEN g.final_score < 60 THEN 1 ELSE 0 END) / COUNT(g.final_score)) * 100, 2) as failure_rate
                FROM mata_pelajaran s
                LEFT JOIN nilai g ON g.subject_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY s.id, s.name
                ORDER BY failure_rate DESC
            ');
        }
        $distribution['subject_difficulty'] = $stmt->fetchAll();
        
        return $distribution;
    }
    
    /**
     * Get student progress tracking
     */
    private function getStudentProgress(string $grade = ''): array {
        $progress = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Students with improving grades
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    s.name as student_name,
                    c.name as class_name,
                    AVG(g.final_score) as current_avg,
                    COUNT(g.final_score) as grade_count
                FROM siswa s
                LEFT JOIN kelas c ON c.id = s.class_id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY s.id, s.name, c.name
                HAVING grade_count >= 3
                ORDER BY current_avg DESC
                LIMIT 20
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    s.name as student_name,
                    c.name as class_name,
                    AVG(g.final_score) as current_avg,
                    COUNT(g.final_score) as grade_count
                FROM siswa s
                LEFT JOIN kelas c ON c.id = s.class_id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY s.id, s.name, c.name
                HAVING grade_count >= 3
                ORDER BY current_avg DESC
                LIMIT 20
            ');
        }
        $progress['top_performers'] = $stmt->fetchAll();
        
        // Students needing attention
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    s.name as student_name,
                    c.name as class_name,
                    AVG(g.final_score) as current_avg,
                    COUNT(g.final_score) as grade_count
                FROM siswa s
                LEFT JOIN kelas c ON c.id = s.class_id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY s.id, s.name, c.name
                HAVING grade_count >= 3 AND AVG(g.final_score) < 70
                ORDER BY current_avg ASC
                LIMIT 20
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    s.name as student_name,
                    c.name as class_name,
                    AVG(g.final_score) as current_avg,
                    COUNT(g.final_score) as grade_count
                FROM siswa s
                LEFT JOIN kelas c ON c.id = s.class_id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY s.id, s.name, c.name
                HAVING grade_count >= 3 AND AVG(g.final_score) < 70
                ORDER BY current_avg ASC
                LIMIT 20
            ');
        }
        $progress['needs_attention'] = $stmt->fetchAll();
        
        return $progress;
    }
    
    /**
     * Get teacher performance metrics
     */
    private function getTeacherPerformance(string $grade = ''): array {
        $performance = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Teachers with their class performance
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    u.name as teacher_name,
                    c.name as class_name,
                    COUNT(DISTINCT s.id) as student_count,
                    AVG(g.final_score) as avg_class_score,
                    COUNT(g.final_score) as grade_count
                FROM pengguna u
                LEFT JOIN kelas c ON c.homeroom_teacher_id = u.id
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE u.role = "guru" AND g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY u.id, u.name, c.id, c.name
                ORDER BY avg_class_score DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    u.name as teacher_name,
                    c.name as class_name,
                    COUNT(DISTINCT s.id) as student_count,
                    AVG(g.final_score) as avg_class_score,
                    COUNT(g.final_score) as grade_count
                FROM pengguna u
                LEFT JOIN kelas c ON c.homeroom_teacher_id = u.id
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE u.role = "guru" AND g.final_score IS NOT NULL
                GROUP BY u.id, u.name, c.id, c.name
                ORDER BY avg_class_score DESC
            ');
        }
        $performance['teacher_class_performance'] = $stmt->fetchAll();
        
        return $performance;
    }
    
    /**
     * Get class comparison data
     */
    private function getClassComparison(string $grade = ''): array {
        $comparison = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Class performance comparison
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    c.name as class_name,
                    COUNT(DISTINCT s.id) as student_count,
                    AVG(g.final_score) as avg_score,
                    COUNT(g.final_score) as total_grades,
                    SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) as passing_grades,
                    ROUND((SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) / COUNT(g.final_score)) * 100, 2) as passing_rate
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY c.id, c.name
                ORDER BY avg_score DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    c.name as class_name,
                    COUNT(DISTINCT s.id) as student_count,
                    AVG(g.final_score) as avg_score,
                    COUNT(g.final_score) as total_grades,
                    SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) as passing_grades,
                    ROUND((SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) / COUNT(g.final_score)) * 100, 2) as passing_rate
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY c.id, c.name
                ORDER BY avg_score DESC
            ');
        }
        $comparison['class_performance'] = $stmt->fetchAll();
        
        return $comparison;
    }
    
    /**
     * Get KPIs (Key Performance Indicators)
     */
    public function getKPIs(string $grade = ''): array {
        $kpis = [];
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        
        // Overall system KPIs
        if ($gradeLike) {
            $total_students = $this->pdo->prepare('SELECT COUNT(*) FROM siswa s JOIN kelas c ON c.id = s.class_id WHERE c.name LIKE ?');
            $total_students->execute([$gradeLike]);
            $total_students = $total_students->fetchColumn();

            $total_grades = $this->pdo->prepare('SELECT COUNT(*) FROM nilai g JOIN siswa s ON s.id = g.student_id JOIN kelas c ON c.id = s.class_id WHERE g.final_score IS NOT NULL AND c.name LIKE ?');
            $total_grades->execute([$gradeLike]);
            $total_grades = $total_grades->fetchColumn();

            $avg_score = $this->pdo->prepare('SELECT AVG(g.final_score) FROM nilai g JOIN siswa s ON s.id = g.student_id JOIN kelas c ON c.id = s.class_id WHERE g.final_score IS NOT NULL AND c.name LIKE ?');
            $avg_score->execute([$gradeLike]);
            $avg_score = $avg_score->fetchColumn();

            $passing_rate = $this->pdo->prepare('SELECT ROUND((SUM(CASE WHEN g.final_score >= 75 THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) FROM nilai g JOIN siswa s ON s.id = g.student_id JOIN kelas c ON c.id = s.class_id WHERE g.final_score IS NOT NULL AND c.name LIKE ?');
            $passing_rate->execute([$gradeLike]);
            $passing_rate = $passing_rate->fetchColumn();
        } else {
            $total_students = $this->pdo->query('SELECT COUNT(*) FROM siswa')->fetchColumn();
            $total_grades = $this->pdo->query('SELECT COUNT(*) FROM nilai WHERE final_score IS NOT NULL')->fetchColumn();
            $avg_score = $this->pdo->query('SELECT AVG(final_score) FROM nilai WHERE final_score IS NOT NULL')->fetchColumn();
            $passing_rate = $this->pdo->query('SELECT ROUND((SUM(CASE WHEN final_score >= 75 THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) FROM nilai WHERE final_score IS NOT NULL')->fetchColumn();
        }
        
        $kpis['overall'] = [
            'total_students' => (int)$total_students,
            'total_grades' => (int)$total_grades,
            'average_score' => round($avg_score, 2),
            'passing_rate' => $passing_rate ?: 0
        ];
        
        // Attendance KPIs
        if ($gradeLike) {
            $total_attendance = $this->pdo->prepare('SELECT COUNT(*) FROM kehadiran a JOIN siswa s ON s.id = a.student_id JOIN kelas c ON c.id = s.class_id WHERE c.name LIKE ?');
            $total_attendance->execute([$gradeLike]);
            $total_attendance = $total_attendance->fetchColumn();

            $present_count = $this->pdo->prepare('SELECT SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) FROM kehadiran a JOIN siswa s ON s.id = a.student_id JOIN kelas c ON c.id = s.class_id WHERE c.name LIKE ?');
            $present_count->execute([$gradeLike]);
            $present_count = $present_count->fetchColumn();
        } else {
            $total_attendance = $this->pdo->query('SELECT COUNT(*) FROM kehadiran')->fetchColumn();
            $present_count = $this->pdo->query('SELECT SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) FROM kehadiran')->fetchColumn();
        }
        $attendance_rate = $total_attendance > 0 ? round(($present_count / $total_attendance) * 100, 2) : 0;
        
        $kpis['attendance'] = [
            'total_records' => (int)$total_attendance,
            'present_count' => (int)$present_count,
            'attendance_rate' => $attendance_rate
        ];
        
        return $kpis;
    }
}

// Chart Data Generator
class ChartDataGenerator {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Generate data for grade distribution chart
     */
    public function getGradeDistributionChart(string $grade = ''): array {
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    CASE 
                        WHEN g.final_score >= 90 THEN "A (90-100)"
                        WHEN g.final_score >= 80 THEN "B (80-89)"
                        WHEN g.final_score >= 70 THEN "C (70-79)"
                        WHEN g.final_score >= 60 THEN "D (60-69)"
                        ELSE "E (< 60)"
                    END as grade_range,
                    COUNT(*) as count,
                    CASE 
                        WHEN g.final_score >= 90 THEN 1
                        WHEN g.final_score >= 80 THEN 2
                        WHEN g.final_score >= 70 THEN 3
                        WHEN g.final_score >= 60 THEN 4
                        ELSE 5
                    END as sort_order
                FROM nilai g
                JOIN siswa s ON s.id = g.student_id
                JOIN kelas c ON c.id = s.class_id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY grade_range, sort_order
                ORDER BY sort_order
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    CASE 
                        WHEN final_score >= 90 THEN "A (90-100)"
                        WHEN final_score >= 80 THEN "B (80-89)"
                        WHEN final_score >= 70 THEN "C (70-79)"
                        WHEN final_score >= 60 THEN "D (60-69)"
                        ELSE "E (< 60)"
                    END as grade_range,
                    COUNT(*) as count,
                    CASE 
                        WHEN final_score >= 90 THEN 1
                        WHEN final_score >= 80 THEN 2
                        WHEN final_score >= 70 THEN 3
                        WHEN final_score >= 60 THEN 4
                        ELSE 5
                    END as sort_order
                FROM nilai 
                WHERE final_score IS NOT NULL
                GROUP BY grade_range, sort_order
                ORDER BY sort_order
            ');
        }
        
        $data = $stmt->fetchAll();
        
        return [
            'labels' => array_column($data, 'grade_range'),
            'data' => array_column($data, 'count'),
            'colors' => ['#10B981', '#3B82F6', '#F59E0B', '#EF4444', '#6B7280']
        ];
    }
    
    /**
     * Generate data for attendance trend chart
     */
    public function getAttendanceTrendChart(string $grade = ''): array {
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    DATE_FORMAT(a.date, "%Y-%m-%d") as date,
                    COUNT(*) as total_students,
                    SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) as present,
                    ROUND((SUM(CASE WHEN a.status = "hadir" THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) as attendance_rate
                FROM kehadiran a
                JOIN siswa s ON s.id = a.student_id
                JOIN kelas c ON c.id = s.class_id
                WHERE a.date >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND c.name LIKE ?
                GROUP BY a.date
                ORDER BY a.date ASC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    DATE_FORMAT(date, "%Y-%m-%d") as date,
                    COUNT(*) as total_students,
                    SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) as present,
                    ROUND((SUM(CASE WHEN status = "hadir" THEN 1 ELSE 0 END) / COUNT(*)) * 100, 2) as attendance_rate
                FROM kehadiran 
                WHERE date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY date
                ORDER BY date ASC
            ');
        }
        
        $data = $stmt->fetchAll();
        
        return [
            'labels' => array_column($data, 'date'),
            'datasets' => [
                [
                    'label' => 'Attendance Rate (%)',
                    'data' => array_column($data, 'attendance_rate'),
                    'borderColor' => '#3B82F6',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.1)',
                    'fill' => true
                ]
            ]
        ];
    }
    
    /**
     * Generate data for subject performance chart
     */
    public function getSubjectPerformanceChart(string $grade = ''): array {
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    s.name as subject_name,
                    AVG(g.final_score) as avg_score,
                    COUNT(g.final_score) as grade_count
                FROM mata_pelajaran s
                LEFT JOIN nilai g ON g.subject_id = s.id AND g.student_id IN (
                    SELECT id FROM siswa WHERE class_id IN (SELECT id FROM kelas WHERE name LIKE ?)
                )
                WHERE g.final_score IS NOT NULL
                GROUP BY s.id, s.name
                ORDER BY avg_score DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    s.name as subject_name,
                    AVG(g.final_score) as avg_score,
                    COUNT(g.final_score) as grade_count
                FROM mata_pelajaran s
                LEFT JOIN nilai g ON g.subject_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY s.id, s.name
                ORDER BY avg_score DESC
            ');
        }
        
        $data = $stmt->fetchAll();
        
        return [
            'labels' => array_column($data, 'subject_name'),
            'datasets' => [
                [
                    'label' => 'Average Score',
                    'data' => array_column($data, 'avg_score'),
                    'backgroundColor' => [
                        '#EF4444', '#F97316', '#F59E0B', '#10B981', '#3B82F6',
                        '#8B5CF6', '#EC4899', '#6B7280', '#14B8A6', '#F43F5E'
                    ]
                ]
            ]
        ];
    }
    
    /**
     * Generate data for class comparison chart
     */
    public function getClassComparisonChart(string $grade = ''): array {
        $gradeLike = in_array($grade, ['VII', 'VIII', 'IX'], true) ? ($grade . ' %') : null;
        if ($gradeLike) {
            $stmt = $this->pdo->prepare('
                SELECT 
                    c.name as class_name,
                    AVG(g.final_score) as avg_score,
                    COUNT(DISTINCT s.id) as student_count
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL AND c.name LIKE ?
                GROUP BY c.id, c.name
                ORDER BY avg_score DESC
            ');
            $stmt->execute([$gradeLike]);
        } else {
            $stmt = $this->pdo->query('
                SELECT 
                    c.name as class_name,
                    AVG(g.final_score) as avg_score,
                    COUNT(DISTINCT s.id) as student_count
                FROM kelas c
                LEFT JOIN siswa s ON s.class_id = c.id
                LEFT JOIN nilai g ON g.student_id = s.id
                WHERE g.final_score IS NOT NULL
                GROUP BY c.id, c.name
                ORDER BY avg_score DESC
            ');
        }
        
        $data = $stmt->fetchAll();
        
        return [
            'labels' => array_column($data, 'class_name'),
            'datasets' => [
                [
                    'label' => 'Average Score',
                    'data' => array_column($data, 'avg_score'),
                    'backgroundColor' => 'rgba(59, 130, 246, 0.8)',
                    'borderColor' => '#3B82F6',
                    'borderWidth' => 1
                ],
                [
                    'label' => 'Student Count',
                    'data' => array_column($data, 'student_count'),
                    'backgroundColor' => 'rgba(16, 185, 129, 0.8)',
                    'borderColor' => '#10B981',
                    'borderWidth' => 1,
                    'yAxisID' => 'y1'
                ]
            ]
        ];
    }
}
?>
