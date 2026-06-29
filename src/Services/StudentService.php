<?php

namespace App\Services;

use PDO;

class StudentService
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int, array{id:int, name:string, class_name:?string}> */
    public function listWithClassOrderedByName(): array
    {
        $stmt = $this->pdo->query('
            SELECT s.id, s.name, c.name AS class_name
            FROM siswa s
            LEFT JOIN kelas c ON c.id = s.class_id
            ORDER BY s.name
        ');

        return $stmt->fetchAll();
    }

    /** @return array<int, array{id:int, name:string}> */
    public function listByClassId(int $classId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, name
            FROM siswa
            WHERE class_id = ?
            ORDER BY name
        ');
        $stmt->execute([$classId]);

        return $stmt->fetchAll();
    }

    /**
     * Students visible to a homeroom/subject teacher.
     *
     * @return array<int, array{id:int, name:string, class_name:?string}>
     */
    public function listForTeacher(int $teacherUserId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT DISTINCT s.id, s.name, c.name AS class_name
            FROM siswa s
            LEFT JOIN kelas c ON c.id = s.class_id
            LEFT JOIN kelas hc ON hc.id = s.class_id AND hc.homeroom_teacher_id = ?
            LEFT JOIN penugasan_guru ta ON ta.class_id = s.class_id AND ta.teacher_id = ?
            WHERE hc.id IS NOT NULL OR ta.id IS NOT NULL
            ORDER BY s.name
        ');
        $stmt->execute([$teacherUserId, $teacherUserId]);

        return $stmt->fetchAll();
    }
}
