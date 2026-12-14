<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Repositories\ExamRepository;
use App\Services\AuditService;
use Medoo\Medoo;

final class UploadController
{
    public function __construct(
        private readonly ExamRepository $exams,
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AuditService $audit,
        private readonly array $config
    ) {
    }

    public function store(Request $request): Response
    {
        $examId = (int) $request->param('id');
        if (!$this->exams->findById($examId)) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $file = $request->files['file'] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return Response::error('UPLOAD_MISSING', 'Yuklenecek optik form dosyasi bulunamadi.', 422);
        }

        $maxBytes = (int) ($this->config['upload']['max_bytes'] ?? (25 * 1024 * 1024));
        $fileSize = (int) ($file['size'] ?? 0);
        if ($fileSize <= 0 || $fileSize > $maxBytes) {
            return Response::error('FILE_TOO_LARGE', 'Dosya boyutu izin verilen sinirlarin disinda.', 413);
        }

        $originalName = basename((string) ($file['name'] ?? 'form.jpg'));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExts = ['jpg', 'jpeg', 'png', 'pdf'];
        if (!in_array($ext, $allowedExts, true)) {
            return Response::error('INVALID_EXTENSION', 'Yalnizca JPG, PNG veya PDF dosyalari yuklenebilir.', 422);
        }

        $tmpPath = (string) $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        $magicValid = $this->verifyMagicBytes($tmpPath, $ext);

        $allowedMimes = ['image/jpeg', 'image/png', 'application/pdf'];
        if (!in_array($detectedMime, $allowedMimes, true) || !$magicValid) {
            return Response::error('INVALID_FILE_SIGNATURE', 'Dosya icerigi uzantisiyla uyusmuyor veya bozuk.', 422);
        }

        $schoolId = $this->context->requireSchoolId();
        $targetDir = rtrim((string) $this->config['upload']['storage_path'], '/\\') . DIRECTORY_SEPARATOR . 'school_' . $schoolId;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0775, true);
        }

        $randomName = bin2hex(random_bytes(16)) . '.' . $ext;
        $relativePath = 'school_' . $schoolId . '/' . $randomName;
        $absolutePath = $targetDir . DIRECTORY_SEPARATOR . $randomName;

        if (!@move_uploaded_file($tmpPath, $absolutePath)) {
            // Support CLI / PHPUnit copy fallback for non-HTTP uploaded temp files
            if (!@copy($tmpPath, $absolutePath)) {
                return Response::error('STORAGE_ERROR', 'Dosya sunucuya kaydedilemedi.', 500);
            }
        }

        $pageCount = max(1, (int) ($_POST['page_count'] ?? $request->query('page_count') ?? 1));

        $this->db->insert('uploads', [
            'school_id' => $schoolId,
            'exam_id' => $examId,
            'original_name' => mb_substr($originalName, 0, 250),
            'stored_path' => $relativePath,
            'mime' => $detectedMime,
            'file_size' => $fileSize,
            'page_count' => $pageCount,
            'status' => 'uploaded',
            'uploaded_by' => $this->context->userId(),
        ]);
        $uploadId = (int) $this->db->id();

        $this->audit->record('upload.create', 'upload', $uploadId, null, [
            'exam_id' => $examId,
            'original_name' => $originalName,
            'mime' => $detectedMime,
        ], $request->ip());

        return Response::created([
            'id' => $uploadId,
            'exam_id' => $examId,
            'original_name' => $originalName,
            'mime' => $detectedMime,
            'file_size' => $fileSize,
            'page_count' => $pageCount,
            'status' => 'uploaded',
        ]);
    }

    public function listByExam(Request $request): Response
    {
        $examId = (int) $request->param('id');
        if (!$this->exams->findById($examId)) {
            return Response::error('NOT_FOUND', 'Sinav bulunamadi.', 404);
        }

        $rows = $this->db->select('uploads', [
            'id', 'exam_id', 'original_name', 'mime', 'file_size', 'page_count', 'status', 'created_at'
        ], [
            'school_id' => $this->context->requireSchoolId(),
            'exam_id' => $examId,
            'ORDER' => ['id' => 'DESC'],
        ]) ?: [];

        return Response::ok($rows);
    }

    /**
     * Streams a stored upload file only after auth + tenant ownership checks.
     */
    public function serveFile(Request $request): Response
    {
        $uploadId = (int) $request->param('id');
        $schoolId = $this->context->requireSchoolId();

        $upload = $this->db->get('uploads', '*', [
            'id' => $uploadId,
            'school_id' => $schoolId,
        ]);
        if (!$upload) {
            return Response::error('NOT_FOUND', 'Dosya bulunamadi.', 404);
        }

        $baseDir = realpath((string) $this->config['upload']['storage_path']);
        $fullPath = $baseDir ? realpath($baseDir . DIRECTORY_SEPARATOR . $upload['stored_path']) : false;

        if (!$baseDir || !$fullPath || !str_starts_with($fullPath, $baseDir) || !is_file($fullPath)) {
            return Response::error('FILE_MISSING', 'Dosya diskte bulunamadi.', 404);
        }

        $content = (string) file_get_contents($fullPath);
        return Response::raw($content, (string) $upload['mime'], 200, [
            'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => 'inline; filename="' . basename((string) $upload['original_name']) . '"',
        ]);
    }

    private function verifyMagicBytes(string $path, string $ext): bool
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $bytes = fread($fh, 8);
        fclose($fh);
        if ($bytes === false || strlen($bytes) < 4) {
            return false;
        }

        return match ($ext) {
            'jpg', 'jpeg' => str_starts_with($bytes, "\xFF\xD8\xFF"),
            'png' => str_starts_with($bytes, "\x89PNG\r\n\x1A\n"),
            'pdf' => str_starts_with($bytes, '%PDF'),
            default => false,
        };
    }
}
