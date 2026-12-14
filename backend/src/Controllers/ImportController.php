<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Services\ImportService;

final class ImportController
{
    public function __construct(
        private readonly ImportService $importService,
        private readonly RequestContext $context,
        private readonly array $config
    ) {
    }

    private function checkImportPermission(string $type): ?Response
    {
        if ($type === 'outcomes') {
            return Response::error(
                'STATIC_CATALOG_READONLY',
                'Kazanım listesi sabit sistem verisidir; Excel ile içe aktarma kapalıdır.',
                403
            );
        }
        if ($this->context->role() === 'teacher') {
            return Response::error('FORBIDDEN', 'Bu içe aktarma işlemi için okul yöneticisi yetkisi gereklidir.', 403);
        }
        return null;
    }

    public function template(Request $request): Response
    {
        $type = (string) $request->query('type', 'students');
        if ($denied = $this->checkImportPermission($type)) {
            return $denied;
        }
        $binary = $this->importService->generateTemplateXlsx($type);

        return Response::raw(
            $binary,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            200,
            ['Content-Disposition' => "attachment; filename=\"optikanaliz_{$type}_sablon.xlsx\""]
        );
    }

    public function preview(Request $request): Response
    {
        $type = (string) ($request->query('type') ?? $_POST['type'] ?? 'students');
        if ($denied = $this->checkImportPermission($type)) {
            return $denied;
        }
        $file = $request->files['file'] ?? null;

        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return Response::error('UPLOAD_MISSING', 'Lutfen gecerli bir Excel (.xlsx/.xls) veya CSV dosyasi yukleyin.', 422);
        }

        $maxBytes = (int) ($this->config['upload']['max_bytes'] ?? (25 * 1024 * 1024));
        if ((int) ($file['size'] ?? 0) > $maxBytes) {
            return Response::error('FILE_TOO_LARGE', 'Dosya boyutu izin verilen siniri asiyor.', 413);
        }

        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return Response::error('INVALID_EXTENSION', 'Yalnizca .xlsx, .xls veya .csv dosyalari desteklenir.', 422);
        }

        // Magic byte check for xlsx (ZIP PK header) / xls (OLE2) / text csv
        $tmpPath = (string) $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        $allowedMimes = [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip',
            'application/vnd.ms-excel',
            'application/octet-stream',
            'text/plain',
            'text/csv',
            'application/csv',
        ];
        if (!in_array($detectedMime, $allowedMimes, true)) {
            return Response::error('INVALID_MIME', "Desteklenmeyen dosya icerigi ({$detectedMime}).", 422);
        }

        $result = $this->importService->previewFile($type, $tmpPath);
        return Response::ok($result);
    }

    public function commit(Request $request): Response
    {
        $input = $request->json();
        $type = (string) ($input['type'] ?? '');
        if ($denied = $this->checkImportPermission($type)) {
            return $denied;
        }
        $rows = $input['rows'] ?? null;

        if (!is_array($rows) || empty($rows)) {
            return Response::error('EMPTY_ROWS', 'Kaydedilecek gecerli satir bulunamadi.', 422);
        }

        $summary = $this->importService->commitRows($type, $rows, $request->ip());
        return Response::ok($summary);
    }
}
