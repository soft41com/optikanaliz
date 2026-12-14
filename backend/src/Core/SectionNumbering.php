<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Resolves per-subject 1-based question numbering (section_q_no) from exam_sections.
 * Internal q_no / base_q_no remains globally unique (1..N) while every subject starts at 1.
 */
final class SectionNumbering
{
    /**
     * Builds a lookup table keyed by global question number (1..N):
     * [qNo => ['section_q_no' => int, 'subject_name' => string, 'section_index' => int]]
     *
     * @param array<int, array{from_q: int|string, to_q: int|string, subject_name?: ?string}> $sections
     */
    public static function buildMap(array $sections): array
    {
        $map = [];
        foreach (array_values($sections) as $sIdx => $sec) {
            $from = (int) ($sec['from_q'] ?? 0);
            $to = (int) ($sec['to_q'] ?? 0);
            $name = (string) ($sec['subject_name'] ?? 'Genel');
            if ($from < 1 || $to < $from) {
                continue;
            }
            for ($q = $from; $q <= $to; $q++) {
                $map[$q] = [
                    'section_q_no' => ($q - $from) + 1,
                    'subject_name' => $name,
                    'section_index' => $sIdx,
                ];
            }
        }
        return $map;
    }

    public static function resolve(array $map, int $globalQNo, ?string $fallbackSubject = null): array
    {
        if (isset($map[$globalQNo])) {
            return $map[$globalQNo];
        }
        return [
            'section_q_no' => $globalQNo,
            'subject_name' => $fallbackSubject ?: 'Genel',
            'section_index' => 999,
        ];
    }
}
