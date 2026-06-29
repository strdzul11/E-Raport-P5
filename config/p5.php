<?php
class P5Service
{
    public static function getDimensions(): array
    {
        return [
            'beriman' => [
                'id' => 'Beriman, Bertakwa Kepada Tuhan YME, dan Berakhlak Mulia',
                'en' => 'Faith, Piety to Almighty God, and Noble Character'
            ],
            'berkebinekaan' => [
                'id' => 'Berkebinekaan Global',
                'en' => 'Global Diversity'
            ],
            'gotong_royong' => [
                'id' => 'Bergotong Royong',
                'en' => 'Mutual Cooperation'
            ],
            'mandiri' => [
                'id' => 'Mandiri',
                'en' => 'Independence'
            ],
            'bernalar_kritis' => [
                'id' => 'Bernalar Kritis',
                'en' => 'Critical Reasoning'
            ],
            'kreatif' => [
                'id' => 'Kreatif',
                'en' => 'Creativity'
            ]
        ];
    }

    public static function getDimensionLabel(string $dimension, string $lang = 'id'): string
    {
        $dims = self::getDimensions();
        return $dims[$dimension][$lang] ?? $dims[$dimension]['id'] ?? $dimension;
    }

    public static function getPredicates(): array
    {
        return [
            'BB' => [
                'name' => 'Belum Berkembang',
                'desc' => 'Siswa masih memerlukan bimbingan intensif dalam aspek ini.'
            ],
            'MB' => [
                'name' => 'Mulai Berkembang',
                'desc' => 'Siswa mulai menunjukkan perilaku yang diharapkan.'
            ],
            'BSH' => [
                'name' => 'Berkembang Sesuai Harapan',
                'desc' => 'Siswa telah menunjukkan perilaku sesuai indikator pembelajaran.'
            ],
            'SB' => [
                'name' => 'Sangat Berkembang',
                'desc' => 'Siswa konsisten menunjukkan perilaku di atas target dan menginspirasi teman.'
            ]
        ];
    }

    public static function getPredicateLabel(string $pred): string
    {
        $preds = self::getPredicates();
        return $preds[$pred]['name'] ?? $pred;
    }

    // Projects CRUD
    public static function getProjects(PDO $pdo, int $yearId, int $semId, int $classId): array
    {
        $stmt = $pdo->prepare('
            SELECT * FROM proyek_p5 
            WHERE academic_year_id = ? AND semester_id = ? AND class_id = ?
            ORDER BY id DESC
        ');
        $stmt->execute([$yearId, $semId, $classId]);
        return $stmt->fetchAll();
    }

    public static function getProject(PDO $pdo, int $projectId): ?array
    {
        $stmt = $pdo->prepare('SELECT * FROM proyek_p5 WHERE id = ? LIMIT 1');
        $stmt->execute([$projectId]);
        return $stmt->fetch() ?: null;
    }

    public static function saveProject(PDO $pdo, int $yearId, int $semId, int $classId, string $theme, string $title, string $description, ?int $id = null): int
    {
        if ($id) {
            $stmt = $pdo->prepare('
                UPDATE proyek_p5 
                SET theme = ?, title = ?, description = ? 
                WHERE id = ? AND academic_year_id = ? AND semester_id = ? AND class_id = ?
            ');
            $stmt->execute([$theme, $title, $description, $id, $yearId, $semId, $classId]);
            return $id;
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO proyek_p5 (academic_year_id, semester_id, class_id, theme, title, description)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([$yearId, $semId, $classId, $theme, $title, $description]);
            return (int) $pdo->lastInsertId();
        }
    }

    public static function deleteProject(PDO $pdo, int $projectId): void
    {
        $stmt = $pdo->prepare('DELETE FROM proyek_p5 WHERE id = ?');
        $stmt->execute([$projectId]);
    }

    // Scores CRUD
    public static function getProjectScores(PDO $pdo, int $projectId): array
    {
        $stmt = $pdo->prepare('
            SELECT * FROM nilai_p5 
            WHERE p5_project_id = ?
        ');
        $stmt->execute([$projectId]);
        $rows = $stmt->fetchAll();
        
        $scores = [];
        foreach ($rows as $row) {
            $scores[$row['student_id']][$row['dimension']] = [
                'score' => $row['score'],
                'description' => $row['description']
            ];
        }
        return $scores;
    }

    public static function saveProjectScores(PDO $pdo, int $projectId, array $studentScores): void
    {
        $stmt = $pdo->prepare('
            INSERT INTO nilai_p5 (student_id, p5_project_id, dimension, score, description)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE score = VALUES(score), description = VALUES(description)
        ');

        foreach ($studentScores as $studentId => $dimensions) {
            foreach ($dimensions as $dim => $data) {
                $score = $data['score'] ?? null;
                $desc = trim((string) ($data['description'] ?? ''));
                
                if (empty($score)) {
                    // Delete score if empty
                    $del = $pdo->prepare('DELETE FROM nilai_p5 WHERE student_id = ? AND p5_project_id = ? AND dimension = ?');
                    $del->execute([$studentId, $projectId, $dim]);
                    continue;
                }
                
                $stmt->execute([$studentId, $projectId, $dim, $score, $desc]);
            }
        }
    }
}
