<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\FormTemplateRepository;
use App\Repositories\SchoolRepository;
use App\Services\AuditService;
use App\Services\FormGeneratorService;

final class TemplateController
{
    public function __construct(
        private readonly FormTemplateRepository $templates,
        private readonly SchoolRepository $schools,
        private readonly FormGeneratorService $formGenerator,
        private readonly RequestContext $context,
        private readonly AuditService $audit
    ) {
    }

    public function index(Request $request): Response
    {
        if ($this->isPlatformSuperAdmin()) {
            $items = $this->templates->listAllForSuperAdmin();
            return Response::ok(array_map(fn (array $t): array => $this->withPermissions($t, null), $items));
        }

        $schoolId = $this->context->requireSchoolId();
        $items = $this->templates->listAvailableForSchool($schoolId);
        return Response::ok(array_map(fn (array $t): array => $this->withPermissions($t, $schoolId), $items));
    }

    public function show(Request $request): Response
    {
        $id = (int) $request->param('id');
        if ($this->isPlatformSuperAdmin()) {
            $tpl = $this->templates->findByIdDecoded($id);
            if (!$tpl) {
                return Response::error('NOT_FOUND', 'Form sablonu bulunamadi.', 404);
            }
            return Response::ok($this->withPermissions($tpl, null));
        }

        $schoolId = $this->context->requireSchoolId();
        $tpl = $this->templates->findAccessible($id, $schoolId);
        if (!$tpl) {
            return Response::error('NOT_FOUND', 'Form sablonu bulunamadi.', 404);
        }
        return Response::ok($this->withPermissions($tpl, $schoolId));
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'required|min:2|max:191',
            'code' => 'required|min:2|max:64',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Sablon bilgileri gecersiz.', 422, $errors);
        }

        $definition = $input['definition'] ?? null;
        if (!is_array($definition) || empty($definition['page']) || empty($definition['fields'])) {
            return Response::error('VALIDATION_ERROR', 'Gecerli bir JSON sablon tanimi (page ve fields) gereklidir.', 422);
        }

        $isGlobalSystem = $this->isPlatformSuperAdmin();
        $schoolId = $isGlobalSystem ? null : $this->context->requireSchoolId();

        $cleanCode = preg_replace('/[^a-zA-Z0-9\-_]/', '', (string) $input['code']) ?: ('tpl-' . time());
        $id = $this->templates->insert([
            'school_id' => $schoolId,
            'code' => $cleanCode,
            'name' => trim((string) $input['name']),
            'definition_json' => json_encode($definition, JSON_UNESCAPED_UNICODE),
            'is_system' => $isGlobalSystem ? 1 : 0,
        ]);

        $this->audit->record(
            'template.create',
            'form_template',
            $id,
            null,
            ['name' => $input['name'], 'is_system' => $isGlobalSystem ? 1 : 0, 'school_id' => $schoolId],
            $request->ip(),
            $schoolId
        );

        $created = $isGlobalSystem
            ? $this->templates->findByIdDecoded($id)
            : $this->templates->findAccessible($id, (int) $schoolId);

        return Response::created($created ? $this->withPermissions($created, $schoolId) : null);
    }

    /**
     * Deletes a form template with strict ownership rules:
     * - Super Admin system templates (is_system = 1) CANNOT be deleted by any school (403).
     * - School private templates (is_system = 0) can ONLY be deleted by their owning school's admin (or Super Admin).
     * - Other schools attempting to delete another school's private template receive 404.
     */
    public function destroy(Request $request): Response
    {
        $id = (int) $request->param('id');
        $tpl = $this->templates->findByIdDecoded($id);
        if (!$tpl) {
            return Response::error('NOT_FOUND', 'Form sablonu bulunamadi.', 404);
        }

        $isSuper = $this->isPlatformSuperAdmin();
        $isSystem = ((int) $tpl['is_system']) === 1 || $tpl['school_id'] === null;

        if ($isSystem) {
            if (!$isSuper) {
                return Response::error(
                    'FORBIDDEN',
                    'Super Admin (sistem) tarafindan olusturulan genel sablonlar okullar tarafindan silinemez.',
                    403
                );
            }
        } elseif (!$isSuper) {
            $schoolId = $this->context->requireSchoolId();
            if ((int) $tpl['school_id'] !== $schoolId) {
                return Response::error('NOT_FOUND', 'Form sablonu bulunamadi.', 404);
            }
        }

        $this->templates->deleteById($id);
        $this->audit->record(
            'template.delete',
            'form_template',
            $id,
            ['name' => $tpl['name'], 'is_system' => $tpl['is_system'], 'school_id' => $tpl['school_id']],
            null,
            $request->ip(),
            $tpl['school_id'] !== null ? (int) $tpl['school_id'] : null
        );

        return Response::ok(['deleted' => true, 'id' => $id]);
    }

    public function downloadPdf(Request $request): Response
    {
        $id = (int) $request->param('id');
        if ($this->isPlatformSuperAdmin()) {
            $tpl = $this->templates->findByIdDecoded($id);
            if (!$tpl) {
                return Response::error('NOT_FOUND', 'Form sablonu bulunamadi.', 404);
            }
            $schoolName = !empty($tpl['school_name']) ? (string) $tpl['school_name'] : 'OptikAnaliz Genel Sablon';
        } else {
            $schoolId = $this->context->requireSchoolId();
            $tpl = $this->templates->findAccessible($id, $schoolId);
            if (!$tpl) {
                return Response::error('NOT_FOUND', 'Form sablonu bulunamadi.', 404);
            }
            $school = $this->schools->findById($schoolId, ['name']);
            $schoolName = (string) ($school['name'] ?? 'OptikAnaliz');
        }

        $examTitle = (string) ($request->query('exam_name') ?: $tpl['name']);

        $pdf = $this->formGenerator->generatePdf($tpl, $schoolName, $examTitle);
        $code = preg_replace('/[^a-zA-Z0-9\-_]/', '', (string) $tpl['code']);

        return Response::raw($pdf, 'application/pdf', 200, [
            'Content-Disposition' => "attachment; filename=\"optik_form_{$code}.pdf\"",
        ]);
    }

    private function isPlatformSuperAdmin(): bool
    {
        return $this->context->isSuperAdmin() && !$this->context->isImpersonating();
    }

    private function withPermissions(array $tpl, ?int $schoolId): array
    {
        $isSuper = $this->isPlatformSuperAdmin();
        $isSchoolAdmin = $this->context->role() === 'school_admin';
        $isSystem = ((int) $tpl['is_system']) === 1 || $tpl['school_id'] === null;

        $canDelete = $isSuper
            || ($isSchoolAdmin && !$isSystem && $schoolId !== null && (int) $tpl['school_id'] === $schoolId);

        $tpl['can_delete'] = $canDelete;
        return $tpl;
    }
}
