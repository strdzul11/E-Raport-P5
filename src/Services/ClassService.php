<?php

namespace App\Services;

use PDO;

class ClassService
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<int, array{id:int, name:string}> */
    public function listAll(): array
    {
        return $this->pdo->query('SELECT id, name FROM kelas ORDER BY name')->fetchAll();
    }

    /** @return array<int, array{id:int, name:string, student_count:int}> */
    public function listWithStudentCounts(): array
    {
        $stmt = $this->pdo->query('
            SELECT c.id, c.name, COUNT(s.id) AS student_count
            FROM kelas c
            LEFT JOIN siswa s ON s.class_id = c.id
            GROUP BY c.id, c.name
            ORDER BY c.name
        ');

        return $stmt->fetchAll();
    }

    public function findNameById(int $classId): ?string
    {
        $stmt = $this->pdo->prepare('SELECT name FROM kelas WHERE id = ? LIMIT 1');
        $stmt->execute([$classId]);
        $row = $stmt->fetch();

        return $row ? (string) $row['name'] : null;
    }
}
