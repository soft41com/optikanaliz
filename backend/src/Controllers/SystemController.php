<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Repositories\StudentRepository;
use App\Services\AuditService;
use Medoo\Medoo;

final class SystemController
{
    public function __construct(
        private readonly Medoo $db,
        private readonly StudentRepository $students,
        private readonly RequestContext $context,
        private readonly AuditService $audit,
        private readonly array $config
    ) {
    }

    public function auditLogs(Request $request): Response
    {
        $limit = max(10, min(500, (int) ($request->query('limit', 100))));
        $entity = $request->query('entity');
        $action = $request->query('action');

        $whereSql = 'WHERE 1=1';
        $params = [];

        if (!$this->context->isSuperAdmin() || $this->context->schoolId() !== null) {
            $whereSql .= ' AND a.school_id = :school_id';
            $params[':school_id'] = $this->context->requireSchoolId();
        }
        if (is_string($entity) && trim($entity) !== '') {
            $whereSql .= ' AND a.entity = :entity';
            $params[':entity'] = trim($entity);
        }
        if (is_string($action) && trim($action) !== '') {
            $whereSql .= ' AND a.action LIKE :action';
            $params[':action'] = '%' . trim($action) . '%';
        }

        $sql = "
            SELECT a.id, a.school_id, a.user_id, a.action, a.entity, a.entity_id,
                   a.old_json, a.new_json, a.ip, a.created_at,
                   u.name AS user_name, u.surname AS user_surname, u.email AS user_email
            FROM audit_logs a
            LEFT JOIN users u ON u.id = a.user_id
            {$whereSql}
            ORDER BY a.id DESC
            LIMIT {$limit}
        ";
        $rows = $this->db->query($sql, $params)->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        return Response::ok($rows);
    }

    public function listKvkkRequests(Request $request): Response
    {
        $schoolId = $this->context->requireSchoolId();
        $rows = $this->db->query(
            'SELECT kr.*, s.student_no, s.name AS student_name, s.surname AS student_surname
             FROM kvkk_requests kr
             LEFT JOIN students s ON s.id = kr.student_id
             WHERE kr.school_id = :school_id
             ORDER BY kr.id DESC
             LIMIT 100',
            [':school_id' => $schoolId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        return Response::ok($rows);
    }

    /**
     * KVKK right-to-be-forgotten anonymization: removes PII while keeping statistical integrity.
     */
    public function anonymizeStudent(Request $request): Response
    {
        $studentId = (int) $request->param('studentId');
        $student = $this->students->findById($studentId);
        if (!$student) {
            return Response::error('NOT_FOUND', 'Ogrenci bulunamadi.', 404);
        }

        $schoolId = $this->context->requireSchoolId();
        $input = $request->json();
        $notes = mb_substr(trim((string) ($input['notes'] ?? 'KVKK talebi uzerine anonimlestirildi.')), 0, 480);

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $anonNo = 'ANON-' . $studentId;
            $this->db->update('students', [
                'student_no' => $anonNo,
                'name' => 'Anonim',
                'surname' => 'Ogrenci',
                'phone_student' => null,
                'phone_parent1' => null,
                'phone_parent2' => null,
                'birth_year' => null,
                'is_anonymized' => 1,
            ], ['id' => $studentId, 'school_id' => $schoolId]);

            // Deactivate any active public share links for this student
            $this->db->update('share_links', ['is_active' => 0], [
                'school_id' => $schoolId,
                'student_id' => $studentId,
            ]);

            $this->db->insert('kvkk_requests', [
                'school_id' => $schoolId,
                'student_id' => $studentId,
                'request_type' => 'anonymize',
                'status' => 'completed',
                'processed_by' => $this->context->userId(),
                'processed_at' => date('Y-m-d H:i:s'),
                'notes' => $notes,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->audit->record('kvkk.anonymize', 'student', $studentId, [
            'student_no' => $student['student_no'],
        ], ['is_anonymized' => 1], $request->ip());

        return Response::ok(['student_id' => $studentId, 'anonymized' => true]);
    }

    public function recordKvkkConsent(Request $request): Response
    {
        $studentId = (int) $request->param('studentId');
        $student = $this->students->findById($studentId);
        if (!$student) {
            return Response::error('NOT_FOUND', 'Ogrenci bulunamadi.', 404);
        }

        $now = date('Y-m-d H:i:s');
        $this->students->updateById($studentId, ['kvkk_consent_at' => $now]);
        $this->audit->record('kvkk.consent', 'student', $studentId, null, ['kvkk_consent_at' => $now], $request->ip());

        return Response::ok(['student_id' => $studentId, 'kvkk_consent_at' => $now]);
    }

    public function systemHealth(Request $request): Response
    {
        $storage = rtrim((string) $this->config['storage_path'], '/\\');
        $dirs = ['uploads', 'logs', 'cache', 'reports', 'backups'];
        $dirStatus = [];
        foreach ($dirs as $d) {
            $p = $storage . DIRECTORY_SEPARATOR . $d;
            if (!is_dir($p)) {
                @mkdir($p, 0775, true);
            }
            $dirStatus[$d] = is_dir($p) && is_writable($p);
        }

        $dbOk = false;
        $dbVersion = '';
        try {
            $dbVersion = (string) $this->db->query('SELECT VERSION()')->fetchColumn();
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        $freeMb = round((@disk_free_space($storage) ?: 0) / (1024 * 1024), 1);

        return Response::ok([
            'status' => $dbOk ? 'healthy' : 'degraded',
            'php_version' => PHP_VERSION,
            'db_connected' => $dbOk,
            'db_version' => $dbVersion,
            'sms_provider' => $this->config['sms']['provider'] ?? 'mock',
            'mail_enabled' => (bool) ($this->config['mail']['enabled'] ?? false),
            'disk_free_mb' => $freeMb,
            'storage_writable' => $dirStatus,
            'pending_sms_queue' => (int) $this->db->count('sms_queue', ['status' => 'pending']),
            'counts' => [
                'schools' => (int) $this->db->count('schools'),
                'users' => (int) $this->db->count('users'),
                'students' => (int) $this->db->count('students'),
                'exams' => (int) $this->db->count('exams'),
                'results' => (int) $this->db->count('exam_results'),
            ],
            'timestamp' => date('c'),
        ]);
    }

    public function createBackup(Request $request): Response
    {
        $schoolId = $this->context->requireSchoolId();
        $backupDir = rtrim((string) $this->config['storage_path'], '/\\') . DIRECTORY_SEPARATOR . 'backups';
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0775, true);
        }

        $snapshot = [
            'generated_at' => date('c'),
            'school_id' => $schoolId,
            'school' => $this->db->get('schools', '*', ['id' => $schoolId]),
            'academic_years' => $this->db->select('academic_years', '*', ['school_id' => $schoolId]) ?: [],
            'classes' => $this->db->select('classes', '*', ['school_id' => $schoolId]) ?: [],
            'subjects' => $this->db->select('subjects', '*', ['school_id' => $schoolId]) ?: [],
            'outcomes' => $this->db->select('outcomes', '*', ['is_system' => 1]) ?: [],
            'students' => $this->db->select('students', '*', ['school_id' => $schoolId]) ?: [],
            'exams' => $this->db->select('exams', '*', ['school_id' => $schoolId]) ?: [],
        ];

        $filename = sprintf('backup_school%d_%s.json', $schoolId, date('Ymd_His'));
        $fullPath = $backupDir . DIRECTORY_SEPARATOR . $filename;
        $json = json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        file_put_contents($fullPath, $json, LOCK_EX);

        $this->audit->record('system.backup.create', 'school', $schoolId, null, ['filename' => $filename], $request->ip());

        return Response::created([
            'filename' => $filename,
            'size_bytes' => strlen((string) $json),
            'created_at' => date('c'),
        ]);
    }

    public function listBackups(Request $request): Response
    {
        $schoolId = $this->context->requireSchoolId();
        $backupDir = rtrim((string) $this->config['storage_path'], '/\\') . DIRECTORY_SEPARATOR . 'backups';
        $files = glob($backupDir . DIRECTORY_SEPARATOR . "backup_school{$schoolId}_*.json") ?: [];
        rsort($files);

        $list = [];
        foreach ($files as $f) {
            $list[] = [
                'filename' => basename($f),
                'size_bytes' => filesize($f),
                'created_at' => date('c', filemtime($f)),
            ];
        }
        return Response::ok($list);
    }
}
