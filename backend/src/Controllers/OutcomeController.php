<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Repositories\OutcomeRepository;

/**
 * Serves the static (read-only) official curriculum outcomes catalog grouped by
 * exam type (LGS, TYT, AYT, KPSS) -> subject -> unit -> outcomes.
 */
final class OutcomeController
{
    public function __construct(
        private readonly OutcomeRepository $outcomes
    ) {
    }

    public function index(Request $request): Response
    {
        $examType = $request->query('exam_type');
        $subjectName = $request->query('subject_name');
        $q = $request->query('q');

        $items = $this->outcomes->search(
            is_string($examType) ? $examType : null,
            is_string($subjectName) ? $subjectName : null,
            is_string($q) ? $q : null
        );
        $summary = $this->outcomes->catalogSummary();

        return Response::ok($items, [
            'is_static' => true,
            'total' => count($items),
            'exam_types' => $summary,
        ]);
    }

    public function store(Request $request): Response
    {
        return Response::error(
            'STATIC_CATALOG_READONLY',
            'Kazanım listesi sabit sistem verisidir; yeni kazanım eklenemez.',
            403
        );
    }

    public function update(Request $request): Response
    {
        return Response::error(
            'STATIC_CATALOG_READONLY',
            'Kazanım listesi sabit sistem verisidir; düzenleme yapılamaz.',
            403
        );
    }

    public function destroy(Request $request): Response
    {
        return Response::error(
            'STATIC_CATALOG_READONLY',
            'Kazanım listesi sabit sistem verisidir; silme işlemi yapılamaz.',
            403
        );
    }
}
