<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\SubjectRepository;
use App\Services\AuditService;

final class SubjectController
{
    public function __construct(
        private readonly SubjectRepository $subjects,
        private readonly AuditService $audit
    ) {
    }

    public function index(Request $request): Response
    {
        return Response::ok($this->subjects->listAll());
    }

    public function store(Request $request): Response
    {
        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'required|min:2|max:120',
            'code' => 'required|min:2|max:30',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Ders bilgileri gecersiz.', 422, $errors);
        }

        $code = strtoupper(trim((string) $input['code']));
        if ($this->subjects->findByCode($code)) {
            return Response::error('DUPLICATE_SUBJECT', 'Bu ders kodu zaten tanimli.', 409);
        }

        $id = $this->subjects->insert([
            'name' => trim((string) $input['name']),
            'code' => $code,
        ]);

        $this->audit->record('subject.create', 'subject', $id, null, ['name' => $input['name'], 'code' => $code], $request->ip());
        return Response::created($this->subjects->findById($id));
    }

    public function update(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->subjects->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Ders bulunamadi.', 404);
        }

        $input = $request->json();
        $errors = Validator::validate($input, [
            'name' => 'required|min:2|max:120',
            'code' => 'required|min:2|max:30',
        ]);
        if (!empty($errors)) {
            return Response::error('VALIDATION_ERROR', 'Ders bilgileri gecersiz.', 422, $errors);
        }

        $code = strtoupper(trim((string) $input['code']));
        $dup = $this->subjects->findByCode($code);
        if ($dup && (int) $dup['id'] !== $id) {
            return Response::error('DUPLICATE_SUBJECT', 'Bu ders kodu baska bir derste kullaniliyor.', 409);
        }

        $this->subjects->updateById($id, ['name' => trim((string) $input['name']), 'code' => $code]);
        $this->audit->record('subject.update', 'subject', $id, $existing, ['name' => $input['name'], 'code' => $code], $request->ip());
        return Response::ok($this->subjects->findById($id));
    }

    public function destroy(Request $request): Response
    {
        $id = (int) $request->param('id');
        $existing = $this->subjects->findById($id);
        if (!$existing) {
            return Response::error('NOT_FOUND', 'Ders bulunamadi.', 404);
        }

        $this->subjects->deleteById($id);
        $this->audit->record('subject.delete', 'subject', $id, $existing, null, $request->ip());
        return Response::ok(['deleted' => true]);
    }
}
