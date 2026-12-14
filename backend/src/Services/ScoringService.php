<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\RequestContext;
use Medoo\Medoo;

/**
 * Calculates exam answers correctness, nets, optical + open-ended scores,
 * school/class rankings, percentiles, and invalidates analysis cache.
 */
final class ScoringService
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context
    ) {
    }

    /**
     * Recalculates all results for an exam in a single atomic transaction.
     *
     * @return array{exam_id: int, scored_results: int, duration_ms: float}
     */
    public function recalculateExam(int $examId): array
    {
        $t0 = microtime(true);
        $schoolId = $this->context->requireSchoolId();

        $exam = $this->db->get('exams', '*', [
            'id' => $examId,
            'school_id' => $schoolId,
        ]);
        if (!$exam) {
            throw new \RuntimeException('Sinav bulunamadi.', 404);
        }

        $wrongRatio = (float) ($exam['wrong_penalty_ratio'] ?? 0.25);
        $scoring = is_string($exam['scoring_json'])
            ? (json_decode($exam['scoring_json'], true) ?: [])
            : ($exam['scoring_json'] ?? []);
        $baseScore = (float) ($scoring['base_score'] ?? 0);
        $maxScore = (float) ($scoring['max_score'] ?? 100);
        $mode = (string) ($scoring['mode'] ?? 'percent_100');

        // Section coefficients mapped by subject_id
        $sections = $this->db->select('exam_sections', ['subject_id', 'from_q', 'to_q', 'coefficient'], [
            'exam_id' => $examId,
        ]) ?: [];
        $coefBySubject = [];
        foreach ($sections as $sec) {
            $coefBySubject[(int) $sec['subject_id']] = (float) $sec['coefficient'];
        }

        // Load answer keys per booklet: [booklet_id][q_no] => question row
        $questions = $this->db->select('exam_questions', [
            'booklet_id', 'q_no', 'base_q_no', 'subject_id', 'correct_option', 'points', 'is_cancelled', 'accepted_options_json'
        ], ['exam_id' => $examId]) ?: [];

        $keyMap = [];
        $maxOpticalWeighted = 0.0;
        $baseBookletId = (int) ($this->db->get('exam_booklets', 'id', ['exam_id' => $examId, 'is_base' => 1]) ?? 0);

        foreach ($questions as $q) {
            $bid = (int) $q['booklet_id'];
            $qNo = (int) $q['q_no'];
            $accepted = [];
            if (!empty($q['correct_option'])) {
                $accepted[] = strtoupper((string) $q['correct_option']);
            }
            $extra = is_string($q['accepted_options_json']) ? json_decode($q['accepted_options_json'], true) : null;
            if (is_array($extra)) {
                foreach ($extra as $opt) {
                    $accepted[] = strtoupper((string) $opt);
                }
            }
            $accepted = array_values(array_unique($accepted));
            $subId = $q['subject_id'] !== null ? (int) $q['subject_id'] : null;
            $coef = ($subId !== null && isset($coefBySubject[$subId])) ? $coefBySubject[$subId] : 1.0;
            $weight = ((float) $q['points']) * $coef;

            $keyMap[$bid][$qNo] = [
                'base_q_no' => (int) $q['base_q_no'],
                'accepted' => $accepted,
                'is_cancelled' => ((int) $q['is_cancelled']) === 1,
                'weight' => $weight,
            ];

            if ($bid === $baseBookletId || $baseBookletId === 0) {
                $maxOpticalWeighted += $weight;
            }
        }
        if ($maxOpticalWeighted <= 0) {
            $maxOpticalWeighted = max(1.0, (float) $exam['question_count']);
        }

        // Open-ended max points
        $openEndedSpec = is_string($exam['open_ended_json'])
            ? (json_decode($exam['open_ended_json'], true) ?: [])
            : [];
        $maxOpenPoints = 0.0;
        foreach ($openEndedSpec as $oe) {
            $maxOpenPoints += (float) ($oe['max_points'] ?? 0);
        }

        // Load all results + class_id + open-ended totals
        $results = $this->db->query(
            'SELECT er.id, er.student_id, er.booklet_id, s.class_id,
                    COALESCE((SELECT SUM(oes.earned_points) FROM open_ended_scores oes WHERE oes.result_id = er.id), 0) AS open_sum
             FROM exam_results er
             LEFT JOIN students s ON s.id = er.student_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id',
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        if (empty($results)) {
            $this->db->delete('analysis_cache', ['exam_id' => $examId]);
            return ['exam_id' => $examId, 'scored_results' => 0, 'duration_ms' => round((microtime(true) - $t0) * 1000, 2)];
        }

        $resultIds = array_map(static fn ($r) => (int) $r['id'], $results);
        $placeholders = implode(',', array_fill(0, count($resultIds), '?'));
        $ansStmt = $this->db->pdo->prepare(
            "SELECT id, result_id, q_no, marked_option, state FROM exam_answers WHERE result_id IN ({$placeholders})"
        );
        $ansStmt->execute($resultIds);
        $answersByResult = [];
        foreach ($ansStmt->fetchAll(\PDO::FETCH_ASSOC) as $a) {
            $answersByResult[(int) $a['result_id']][] = $a;
        }

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $updateAnsStmt = $pdo->prepare('UPDATE exam_answers SET is_correct = ?, base_q_no = ? WHERE id = ?');
            $computed = [];

            foreach ($results as $r) {
                $rid = (int) $r['id'];
                $bid = (int) ($r['booklet_id'] ?? $baseBookletId);
                $bookletKey = $keyMap[$bid] ?? ($keyMap[$baseBookletId] ?? []);

                $correct = 0;
                $wrong = 0;
                $blank = 0;
                $weightedNet = 0.0;

                foreach ($answersByResult[$rid] ?? [] as $ans) {
                    $qNo = (int) $ans['q_no'];
                    $qKey = $bookletKey[$qNo] ?? null;
                    $baseQ = $qKey ? $qKey['base_q_no'] : $qNo;
                    $state = strtoupper((string) $ans['state']);
                    $marked = $ans['marked_option'] !== null ? strtoupper(trim((string) $ans['marked_option'])) : null;

                    $isCorrect = null;
                    if ($qKey && $qKey['is_cancelled']) {
                        // Standard MEB/OSYM practice: cancelled question counts as correct
                        $isCorrect = 1;
                        $correct++;
                        $weightedNet += $qKey['weight'];
                    } elseif ($state === 'BLANK' || $marked === null || $marked === '') {
                        $isCorrect = null;
                        $blank++;
                    } elseif ($state === 'MULTI') {
                        $isCorrect = 0;
                        $wrong++;
                        $weightedNet -= $qKey ? ($qKey['weight'] * $wrongRatio) : $wrongRatio;
                    } elseif ($qKey && in_array($marked, $qKey['accepted'], true)) {
                        $isCorrect = 1;
                        $correct++;
                        $weightedNet += $qKey['weight'];
                    } else {
                        $isCorrect = 0;
                        $wrong++;
                        $weightedNet -= $qKey ? ($qKey['weight'] * $wrongRatio) : $wrongRatio;
                    }

                    $updateAnsStmt->execute([$isCorrect, $baseQ, (int) $ans['id']]);
                }

                $net = round($correct - ($wrong * $wrongRatio), 2);
                $openSum = round((float) $r['open_sum'], 2);

                // Compute final score
                $opticalRange = max(0.0, ($maxScore - $baseScore) - $maxOpenPoints);
                $clampedWeighted = max(0.0, $weightedNet);
                if ($mode === 'net_weighted') {
                    $score = $baseScore + $clampedWeighted + $openSum;
                } else {
                    $opticalScore = ($clampedWeighted / $maxOpticalWeighted) * $opticalRange;
                    $score = $baseScore + $opticalScore + min($maxOpenPoints, $openSum);
                }
                $score = round(max($baseScore, min($maxScore, $score)), 2);

                $computed[] = [
                    'id' => $rid,
                    'class_id' => $r['class_id'] !== null ? (int) $r['class_id'] : null,
                    'correct' => $correct,
                    'wrong' => $wrong,
                    'blank' => $blank,
                    'net' => $net,
                    'open_ended_score' => $openSum,
                    'score' => $score,
                ];
            }

            // Compute school rank, class rank, and percentile
            usort($computed, static fn ($a, $b) => ($b['score'] <=> $a['score']) ?: ($b['net'] <=> $a['net']));
            $totalN = count($computed);
            $classRankCounters = [];

            $updateResStmt = $pdo->prepare(
                'UPDATE exam_results
                 SET correct_count = ?, wrong_count = ?, blank_count = ?, net = ?, open_ended_score = ?,
                     score = ?, rank_school = ?, rank_class = ?, percentile = ?
                 WHERE id = ?'
            );

            $prevScore = null;
            $schoolRank = 0;
            foreach ($computed as $idx => $row) {
                if ($prevScore === null || $row['score'] < $prevScore) {
                    $schoolRank = $idx + 1;
                    $prevScore = $row['score'];
                }

                $cid = $row['class_id'];
                $classRank = null;
                if ($cid !== null) {
                    $classRankCounters[$cid] = ($classRankCounters[$cid] ?? 0) + 1;
                    $classRank = $classRankCounters[$cid];
                }

                $percentile = $totalN > 1
                    ? round((1 - (($schoolRank - 1) / $totalN)) * 100, 2)
                    : 100.0;

                $updateResStmt->execute([
                    $row['correct'],
                    $row['wrong'],
                    $row['blank'],
                    $row['net'],
                    $row['open_ended_score'],
                    $row['score'],
                    $schoolRank,
                    $classRank,
                    $percentile,
                    $row['id'],
                ]);
            }

            $this->db->delete('analysis_cache', ['exam_id' => $examId]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return [
            'exam_id' => $examId,
            'scored_results' => count($computed),
            'duration_ms' => round((microtime(true) - $t0) * 1000, 2),
        ];
    }
}
