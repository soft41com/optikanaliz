<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\RequestContext;
use Medoo\Medoo;

/**
 * High-performance psychometric & educational analytics service.
 * Uses SQL GROUP BY aggregations + analysis_cache to guarantee <2s response for 500 students x 100 questions.
 */
final class AnalysisService
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly CommentEngineService $commentEngine,
        private readonly array $config
    ) {
    }

    /**
     * 7.1 Question-by-question psychometric analysis:
     * Option distribution, difficulty (p), discrimination (D upper/lower 27%), point-biserial (r_pb),
     * distractor analysis, class heatmap, and suspected answer-key error warnings.
     */
    public function questionAnalysis(int $examId): array
    {
        $schoolId = $this->context->requireSchoolId();
        $cached = $this->getCache($examId, 'questions');
        if ($cached !== null) {
            return $cached;
        }

        $exam = $this->requireExam($examId, $schoolId);

        // Base questions metadata
        $baseBookletId = (int) ($this->db->get('exam_booklets', 'id', ['exam_id' => $examId, 'is_base' => 1]) ?? 0);
        $qMetaRows = $this->db->query(
            'SELECT eq.base_q_no, eq.correct_option, eq.is_cancelled, eq.points,
                    s.name AS subject_name, s.code AS subject_code,
                    o.code AS outcome_code, o.title AS outcome_title
             FROM exam_questions eq
             LEFT JOIN subjects s ON s.id = eq.subject_id
             LEFT JOIN outcomes o ON o.id = eq.outcome_id
             WHERE eq.exam_id = :exam_id AND eq.booklet_id = :booklet_id
             ORDER BY eq.base_q_no ASC',
            [':exam_id' => $examId, ':booklet_id' => $baseBookletId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $metaByQ = [];
        foreach ($qMetaRows as $m) {
            $metaByQ[(int) $m['base_q_no']] = $m;
        }

        $sections = $this->db->query(
            'SELECT es.from_q, es.to_q, s.name AS subject_name
             FROM exam_sections es
             INNER JOIN subjects s ON s.id = es.subject_id
             WHERE es.exam_id = :exam_id
             ORDER BY es.from_q ASC',
            [':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $sectionMap = \App\Core\SectionNumbering::buildMap($sections);

        // Load scored results sorted by score DESC for Upper/Lower 27% & Point-Biserial
        $results = $this->db->query(
            "SELECT er.id, er.score, er.net, s.class_id, CONCAT(c.grade, '-', c.section) AS class_label
             FROM exam_results er
             LEFT JOIN students s ON s.id = er.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             ORDER BY er.score DESC, er.net DESC",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $totalN = count($results);
        if ($totalN === 0) {
            return ['exam_id' => $examId, 'student_count' => 0, 'questions' => [], 'key_alerts' => []];
        }

        $group27 = max(1, (int) round($totalN * 0.27));
        $scoreByResult = [];
        $groupByResult = []; // 'U' = upper 27%, 'L' = lower 27%, 'M' = middle
        $classByResult = [];
        $allClasses = [];
        $scores = [];

        foreach ($results as $idx => $r) {
            $rid = (int) $r['id'];
            $sc = (float) $r['score'];
            $scoreByResult[$rid] = $sc;
            $scores[] = $sc;
            if ($idx < $group27) {
                $groupByResult[$rid] = 'U';
            } elseif ($idx >= $totalN - $group27) {
                $groupByResult[$rid] = 'L';
            } else {
                $groupByResult[$rid] = 'M';
            }
            $cl = $r['class_label'] ?: 'Sınıfsız';
            $classByResult[$rid] = $cl;
            $allClasses[$cl] = ($allClasses[$cl] ?? 0) + 1;
        }

        $meanScore = array_sum($scores) / $totalN;
        $varScore = 0.0;
        foreach ($scores as $sc) {
            $varScore += ($sc - $meanScore) ** 2;
        }
        $sdScore = $totalN > 1 ? sqrt($varScore / $totalN) : 0.0;

        // 1) Fast SQL GROUP BY option distribution
        $distRows = $this->db->query(
            "SELECT ea.base_q_no,
                    CASE
                        WHEN ea.state = 'BLANK' OR ea.marked_option IS NULL THEN 'BLANK'
                        WHEN ea.state = 'MULTI' THEN 'MULTI'
                        ELSE ea.marked_option
                    END AS bucket,
                    COUNT(*) AS cnt,
                    SUM(CASE WHEN ea.is_correct = 1 THEN 1 ELSE 0 END) AS correct_cnt
             FROM exam_answers ea
             INNER JOIN exam_results er ON er.id = ea.result_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             GROUP BY ea.base_q_no, bucket",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $distByQ = [];
        foreach ($distRows as $dr) {
            $q = (int) $dr['base_q_no'];
            $b = (string) $dr['bucket'];
            $distByQ[$q][$b] = (int) $dr['cnt'];
        }

        // 2) Fast SQL GROUP BY class accuracy heatmap
        $classHeatRows = $this->db->query(
            "SELECT ea.base_q_no,
                    COALESCE(CONCAT(c.grade, '-', c.section), 'Sınıfsız') AS class_label,
                    COUNT(*) AS total_cnt,
                    SUM(CASE WHEN ea.is_correct = 1 THEN 1 ELSE 0 END) AS correct_cnt
             FROM exam_answers ea
             INNER JOIN exam_results er ON er.id = ea.result_id
             LEFT JOIN students s ON s.id = er.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             GROUP BY ea.base_q_no, class_label",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $classHeatByQ = [];
        foreach ($classHeatRows as $hr) {
            $q = (int) $hr['base_q_no'];
            $tot = max(1, (int) $hr['total_cnt']);
            $classHeatByQ[$q][(string) $hr['class_label']] = round(((int) $hr['correct_cnt'] / $tot) * 100, 1);
        }

        // 3) Single streaming pass over (result_id, base_q_no, is_correct, marked_option) for D, r_pb, upper-group key check
        $stmt = $this->db->pdo->prepare(
            'SELECT ea.result_id, ea.base_q_no, ea.is_correct, ea.marked_option, ea.state
             FROM exam_answers ea
             INNER JOIN exam_results er ON er.id = ea.result_id
             WHERE er.school_id = ? AND er.exam_id = ?'
        );
        $stmt->execute([$schoolId, $examId]);

        $stats = [];
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $q = (int) $row['base_q_no'];
            $rid = (int) $row['result_id'];
            $isCorr = $row['is_correct'] !== null ? (int) $row['is_correct'] : null;
            $grp = $groupByResult[$rid] ?? 'M';
            $sc = $scoreByResult[$rid] ?? 0.0;

            if (!isset($stats[$q])) {
                $stats[$q] = [
                    'correct' => 0, 'wrong' => 0, 'blank' => 0,
                    'u_correct' => 0, 'l_correct' => 0,
                    'sum_score_correct' => 0.0, 'sum_score_incorrect' => 0.0,
                    'u_opts' => [],
                ];
            }

            if ($isCorr === 1) {
                $stats[$q]['correct']++;
                $stats[$q]['sum_score_correct'] += $sc;
                if ($grp === 'U') $stats[$q]['u_correct']++;
                elseif ($grp === 'L') $stats[$q]['l_correct']++;
            } else {
                $stats[$q]['sum_score_incorrect'] += $sc;
                if ($isCorr === 0) $stats[$q]['wrong']++;
                else $stats[$q]['blank']++;
            }

            if ($grp === 'U' && $row['state'] === 'MARKED' && !empty($row['marked_option'])) {
                $opt = strtoupper((string) $row['marked_option']);
                $stats[$q]['u_opts'][$opt] = ($stats[$q]['u_opts'][$opt] ?? 0) + 1;
            }
        }

        $questionsOut = [];
        $keyAlerts = [];
        $qCount = (int) $exam['question_count'];

        for ($q = 1; $q <= $qCount; $q++) {
            $meta = $metaByQ[$q] ?? [];
            $secInfo = \App\Core\SectionNumbering::resolve($sectionMap, $q, $meta['subject_name'] ?? null);
            $sectionQNo = $secInfo['section_q_no'];
            $subjectLabel = $meta['subject_name'] ?? $secInfo['subject_name'];
            $st = $stats[$q] ?? [
                'correct' => 0, 'wrong' => 0, 'blank' => 0,
                'u_correct' => 0, 'l_correct' => 0,
                'sum_score_correct' => 0.0, 'sum_score_incorrect' => 0.0,
                'u_opts' => [],
            ];

            $correct = $st['correct'];
            $wrong = $st['wrong'];
            $blank = $st['blank'];
            $p = round($correct / $totalN, 4);
            $pUpper = $st['u_correct'] / $group27;
            $pLower = $st['l_correct'] / $group27;
            $D = round($pUpper - $pLower, 4);

            // Point-biserial correlation: r_pb = ((M1 - M0) / SD) * sqrt(p * q)
            $n0 = $totalN - $correct;
            $rPb = 0.0;
            if ($sdScore > 0.0001 && $correct > 0 && $n0 > 0) {
                $m1 = $st['sum_score_correct'] / $correct;
                $m0 = $st['sum_score_incorrect'] / $n0;
                $rPb = round((($m1 - $m0) / $sdScore) * sqrt($p * (1 - $p)), 4);
            }

            $correctOpt = strtoupper((string) ($meta['correct_option'] ?? ''));
            $rawDist = $distByQ[$q] ?? [];
            $buckets = ['A', 'B', 'C', 'D', 'E', 'BLANK', 'MULTI'];
            $distribution = [];
            $strongDistractors = [];
            $unusedDistractors = [];

            foreach ($buckets as $b) {
                $cnt = $rawDist[$b] ?? 0;
                $pct = round(($cnt / $totalN) * 100, 1);
                $distribution[$b] = ['count' => $cnt, 'pct' => $pct];

                if (in_array($b, ['A', 'B', 'C', 'D', 'E'], true) && $b !== $correctOpt) {
                    if ($pct >= 25.0) {
                        $strongDistractors[] = $b;
                    } elseif ($cnt === 0) {
                        $unusedDistractors[] = $b;
                    }
                }
            }

            // Quality warnings & Answer-key error suspicion
            $warnings = [];
            if ($D < 0) {
                $warnings[] = 'Negatif ayırt edicilik (D < 0): Alt grup üst gruptan daha başarılı.';
            } elseif ($D < 0.20 && $totalN >= 5) {
                $warnings[] = 'Düşük ayırt edicilik (D < 0.20): Soru gözden geçirilmeli.';
            }

            // Check if upper 27% group strongly preferred a different option over correct key
            $suspectedKeyError = false;
            if (!empty($st['u_opts']) && $correctOpt !== '' && empty($meta['is_cancelled'])) {
                arsort($st['u_opts']);
                $topUpperOpt = (string) array_key_first($st['u_opts']);
                $topUpperCnt = (int) $st['u_opts'][$topUpperOpt];
                $correctUpperCnt = (int) ($st['u_opts'][$correctOpt] ?? 0);
                if ($topUpperOpt !== $correctOpt && $topUpperCnt > $correctUpperCnt && ($topUpperCnt / $group27) >= 0.45) {
                    $suspectedKeyError = true;
                    $msg = "{$subjectLabel} S{$sectionQNo}: Cevap anahtarını kontrol edin — Üst %27 grubun çoğu '{$correctOpt}' yerine '{$topUpperOpt}' şıkkını işaretlemiş.";
                    $warnings[] = $msg;
                    $keyAlerts[] = [
                        'base_q_no' => $q,
                        'section_q_no' => $sectionQNo,
                        'subject_name' => $subjectLabel,
                        'current_key' => $correctOpt,
                        'suggested_key' => $topUpperOpt,
                        'message' => $msg,
                    ];
                }
            }

            $questionsOut[] = [
                'base_q_no' => $q,
                'section_q_no' => $sectionQNo,
                'subject_name' => $subjectLabel,
                'outcome_code' => $meta['outcome_code'] ?? null,
                'outcome_title' => $meta['outcome_title'] ?? null,
                'correct_option' => $correctOpt ?: null,
                'is_cancelled' => (bool) ($meta['is_cancelled'] ?? false),
                'correct_count' => $correct,
                'wrong_count' => $wrong,
                'blank_count' => $blank,
                'correct_pct' => round($p * 100, 1),
                'difficulty_p' => $p,
                'difficulty_label' => $this->difficultyLabel($p),
                'discrimination_d' => $D,
                'discrimination_label' => $this->discriminationLabel($D),
                'point_biserial' => $rPb,
                'distribution' => $distribution,
                'strong_distractors' => $strongDistractors,
                'unused_distractors' => $unusedDistractors,
                'class_accuracy' => $classHeatByQ[$q] ?? [],
                'suspected_key_error' => $suspectedKeyError,
                'warnings' => $warnings,
            ];
        }

        $payload = [
            'exam_id' => $examId,
            'exam_name' => $exam['name'],
            'student_count' => $totalN,
            'classes' => array_keys($allClasses),
            'key_alerts' => $keyAlerts,
            'questions' => $questionsOut,
        ];

        $this->putCache($schoolId, $examId, 'questions', $payload);
        return $payload;
    }

    /**
     * 7.3 & 7.4 Class / School Analysis + Exam Quality Report (KR-20 / Cronbach alpha, SEM).
     */
    public function classAndQualityAnalysis(int $examId, bool $anonymous = false): array
    {
        $schoolId = $this->context->requireSchoolId();
        $cacheKey = $anonymous ? 'classes_quality_anon' : 'classes_quality';
        $cached = $this->getCache($examId, $cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        $exam = $this->requireExam($examId, $schoolId);

        $rows = $this->db->query(
            "SELECT er.id, er.student_id, er.correct_count, er.wrong_count, er.blank_count,
                    er.net, er.open_ended_score, er.score, er.rank_school, er.rank_class, er.percentile,
                    s.student_no, s.name, s.surname, s.class_id,
                    COALESCE(CONCAT(c.grade, '-', c.section), 'Sınıfsız') AS class_label
             FROM exam_results er
             LEFT JOIN students s ON s.id = er.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             ORDER BY er.score DESC, er.net DESC",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $n = count($rows);
        if ($n === 0) {
            return [
                'exam_id' => $examId,
                'exam_name' => $exam['name'],
                'summary' => null,
                'histogram' => [],
                'bell_curve' => [],
                'classes' => [],
                'ranking' => [],
                'risk_students' => [],
                'subject_heatmap' => [],
                'outcome_mastery' => [],
                'quality' => null,
            ];
        }

        $scores = array_map(static fn ($r) => (float) $r['score'], $rows);
        $nets = array_map(static fn ($r) => (float) $r['net'], $rows);
        $sortedScores = $scores;
        sort($sortedScores);

        $meanScore = array_sum($scores) / $n;
        $meanNet = array_sum($nets) / $n;
        $mid = intdiv($n, 2);
        $median = ($n % 2 === 0) ? ($sortedScores[$mid - 1] + $sortedScores[$mid]) / 2 : $sortedScores[$mid];

        $var = 0.0;
        foreach ($scores as $sc) {
            $var += ($sc - $meanScore) ** 2;
        }
        $stdDev = $n > 1 ? sqrt($var / $n) : 0.0;
        $minScore = $sortedScores[0];
        $maxScore = $sortedScores[$n - 1];

        // 10-bin score histogram + normal bell curve overlay
        $binCount = 10;
        $range = max(10.0, $maxScore - $minScore);
        $binWidth = $range / $binCount;
        $histogram = [];
        $bellCurve = [];
        for ($i = 0; $i < $binCount; $i++) {
            $lo = $minScore + ($i * $binWidth);
            $hi = $lo + $binWidth;
            $center = ($lo + $hi) / 2;
            $cnt = 0;
            foreach ($scores as $sc) {
                if (($i === $binCount - 1 && $sc >= $lo && $sc <= $hi + 0.001) || ($sc >= $lo && $sc < $hi)) {
                    $cnt++;
                }
            }
            $histogram[] = [
                'label' => round($lo, 1) . '–' . round($hi, 1),
                'count' => $cnt,
            ];
            $bellVal = 0.0;
            if ($stdDev > 0.01) {
                $density = (1 / ($stdDev * sqrt(2 * M_PI))) * exp(-0.5 * (($center - $meanScore) / $stdDev) ** 2);
                $bellVal = round($density * $n * $binWidth, 2);
            }
            $bellCurve[] = $bellVal;
        }

        // Class comparison
        $byClass = [];
        foreach ($rows as $r) {
            $cl = (string) $r['class_label'];
            $byClass[$cl][] = $r;
        }
        $classStats = [];
        foreach ($byClass as $label => $list) {
            $scList = array_map(static fn ($x) => (float) $x['score'], $list);
            $netList = array_map(static fn ($x) => (float) $x['net'], $list);
            $cnt = count($list);
            $classStats[] = [
                'class_label' => $label,
                'student_count' => $cnt,
                'avg_score' => round(array_sum($scList) / $cnt, 2),
                'avg_net' => round(array_sum($netList) / $cnt, 2),
                'max_score' => round(max($scList), 2),
                'min_score' => round(min($scList), 2),
            ];
        }
        usort($classStats, static fn ($a, $b) => $b['avg_score'] <=> $a['avg_score']);

        // Subject mastery heatmap by class (SQL GROUP BY)
        $subHeat = $this->db->query(
            "SELECT COALESCE(CONCAT(c.grade, '-', c.section), 'Sınıfsız') AS class_label,
                    COALESCE(sub.name, 'Genel') AS subject_name,
                    COUNT(*) AS total_q,
                    SUM(CASE WHEN ea.is_correct = 1 THEN 1 ELSE 0 END) AS correct_q
             FROM exam_answers ea
             INNER JOIN exam_results er ON er.id = ea.result_id
             INNER JOIN exam_questions eq ON eq.exam_id = er.exam_id AND eq.booklet_id = er.booklet_id AND eq.q_no = ea.q_no
             LEFT JOIN subjects sub ON sub.id = eq.subject_id
             LEFT JOIN students s ON s.id = er.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             GROUP BY class_label, subject_name",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $subjectHeatmap = array_map(static fn ($h) => [
            'class_label' => $h['class_label'],
            'subject_name' => $h['subject_name'],
            'mastery_pct' => round(((int) $h['correct_q'] / max(1, (int) $h['total_q'])) * 100, 1),
        ], $subHeat);

        // Outcome mastery across school ("tekrar edilmesi gereken konular")
        $ocRows = $this->db->query(
            "SELECT o.id AS outcome_id, o.code AS outcome_code, o.title AS outcome_title,
                    COALESCE(NULLIF(o.subject_name, ''), sub.name, 'Genel') AS subject_name,
                    COUNT(*) AS total_attempts,
                    SUM(CASE WHEN ea.is_correct = 1 THEN 1 ELSE 0 END) AS correct_attempts
             FROM exam_answers ea
             INNER JOIN exam_results er ON er.id = ea.result_id
             INNER JOIN exam_questions eq ON eq.exam_id = er.exam_id AND eq.booklet_id = er.booklet_id AND eq.q_no = ea.q_no
             INNER JOIN outcomes o ON o.id = eq.outcome_id
             LEFT JOIN subjects sub ON sub.id = o.subject_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             GROUP BY o.id, o.code, o.title, COALESCE(NULLIF(o.subject_name, ''), sub.name, 'Genel')
             ORDER BY (SUM(CASE WHEN ea.is_correct = 1 THEN 1 ELSE 0 END) / COUNT(*)) ASC",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $outcomeMastery = array_map(static function ($o) {
            $pct = round(((int) $o['correct_attempts'] / max(1, (int) $o['total_attempts'])) * 100, 1);
            return [
                'outcome_id' => (int) $o['outcome_id'],
                'outcome_code' => $o['outcome_code'],
                'outcome_title' => $o['outcome_title'],
                'subject_name' => $o['subject_name'] ?? 'Genel',
                'mastery_pct' => $pct,
                'needs_remediation' => $pct < 55.0,
            ];
        }, $ocRows);

        // KR-20 reliability calculation using raw binary correct counts
        $qAnalysis = $this->questionAnalysis($examId);
        $k = count($qAnalysis['questions']);
        $sumPQ = 0.0;
        $sumP = 0.0;
        $sumD = 0.0;
        foreach ($qAnalysis['questions'] as $qItem) {
            $p = (float) $qItem['difficulty_p'];
            $sumPQ += $p * (1.0 - $p);
            $sumP += $p;
            $sumD += (float) $qItem['discrimination_d'];
        }

        // Variance of raw correct_count (total item score X)
        $correctCounts = array_map(static fn ($r) => (float) $r['correct_count'], $rows);
        $meanRaw = array_sum($correctCounts) / $n;
        $varRaw = 0.0;
        foreach ($correctCounts as $cc) {
            $varRaw += ($cc - $meanRaw) ** 2;
        }
        $varRaw = $n > 1 ? ($varRaw / $n) : 0.0;

        $kr20 = 0.0;
        if ($k > 1 && $varRaw > 0.0001) {
            $kr20 = ($k / ($k - 1)) * (1.0 - ($sumPQ / $varRaw));
            $kr20 = round(max(-1.0, min(1.0, $kr20)), 4);
        }
        $sem = $varRaw > 0 && $kr20 <= 1.0 ? round(sqrt($varRaw) * sqrt(max(0.0, 1.0 - $kr20)), 3) : 0.0;

        // Ranking list (supports anonymous mode!) + Risk list (< mean - 1 SD or score < 40)
        $ranking = [];
        $riskStudents = [];
        $riskCutoff = max(35.0, $meanScore - $stdDev);

        foreach ($rows as $idx => $r) {
            $displayName = $anonymous
                ? 'Öğrenci #' . ($idx + 1)
                : trim(($r['name'] ?? 'Eşleşmemiş') . ' ' . ($r['surname'] ?? ''));

            $entry = [
                'result_id' => (int) $r['id'],
                'student_id' => $r['student_id'] !== null ? (int) $r['student_id'] : null,
                'class_id' => $r['class_id'] !== null ? (int) $r['class_id'] : null,
                'student_no' => $anonymous ? '****' : ($r['student_no'] ?? '—'),
                'full_name' => $displayName,
                'class_label' => $r['class_label'],
                'correct' => (int) $r['correct_count'],
                'wrong' => (int) $r['wrong_count'],
                'blank' => (int) $r['blank_count'],
                'net' => (float) $r['net'],
                'score' => (float) $r['score'],
                'rank_school' => (int) $r['rank_school'],
                'rank_class' => $r['rank_class'] !== null ? (int) $r['rank_class'] : null,
                'percentile' => (float) $r['percentile'],
                'can_view_detail' => true,
            ];
            $ranking[] = $entry;

            if ((float) $r['score'] < $riskCutoff) {
                $riskStudents[] = array_merge($entry, [
                    'reason' => 'Okul ortalamasının belirgin şekilde altında',
                ]);
            }
        }

        $payload = [
            'exam_id' => $examId,
            'exam_name' => $exam['name'],
            'anonymous' => $anonymous,
            'summary' => [
                'student_count' => $n,
                'mean_score' => round($meanScore, 2),
                'median_score' => round($median, 2),
                'std_dev' => round($stdDev, 2),
                'min_score' => round($minScore, 2),
                'max_score' => round($maxScore, 2),
                'mean_net' => round($meanNet, 2),
            ],
            'histogram' => $histogram,
            'bell_curve' => $bellCurve,
            'classes' => $classStats,
            'ranking' => $ranking,
            'risk_students' => array_slice($riskStudents, 0, 30),
            'subject_heatmap' => $subjectHeatmap,
            'outcome_mastery' => $outcomeMastery,
            'quality' => [
                'kr20' => $kr20,
                'reliability_label' => $this->reliabilityLabel($kr20),
                'avg_difficulty_p' => $k > 0 ? round($sumP / $k, 3) : 0,
                'avg_discrimination_d' => $k > 0 ? round($sumD / $k, 3) : 0,
                'sem' => $sem,
                'question_count' => $k,
            ],
        ];

        $this->putCache($schoolId, $examId, $cacheKey, $payload);
        return $payload;
    }

    /**
     * 7.2 Detailed student report card for a specific exam (or latest exam).
     */
    public function studentExamAnalysis(int $examId, int $studentId): array
    {
        $schoolId = $this->context->requireSchoolId();
        $exam = $this->requireExam($examId, $schoolId);

        $result = $this->db->query(
            "SELECT er.*, s.student_no, s.name, s.surname, s.class_id,
                    COALESCE(CONCAT(c.grade, '-', c.section), 'Sınıfsız') AS class_label,
                    eb.code AS booklet_code
             FROM exam_results er
             INNER JOIN students s ON s.id = er.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             LEFT JOIN exam_booklets eb ON eb.id = er.booklet_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id AND er.student_id = :student_id
             LIMIT 1",
            [':school_id' => $schoolId, ':exam_id' => $examId, ':student_id' => $studentId]
        )->fetch(\PDO::FETCH_ASSOC);

        if (!$result) {
            throw new \RuntimeException('Bu ogrenci icin sinav sonucu bulunamadi.', 404);
        }

        $qAnalysis = $this->questionAnalysis($examId);
        $qStatsByBase = [];
        foreach ($qAnalysis['questions'] as $qa) {
            $qStatsByBase[(int) $qa['base_q_no']] = $qa;
        }

        // Student's question-by-question answers joined with subject & outcome
        $ansRows = $this->db->query(
            "SELECT ea.q_no, ea.base_q_no, ea.marked_option, ea.state, ea.is_correct,
                    eq.correct_option, eq.is_cancelled,
                    COALESCE(sub.name, 'Genel') AS subject_name,
                    o.code AS outcome_code, o.title AS outcome_title
             FROM exam_answers ea
             INNER JOIN exam_results er ON er.id = ea.result_id
             INNER JOIN exam_questions eq ON eq.exam_id = er.exam_id AND eq.booklet_id = er.booklet_id AND eq.q_no = ea.q_no
             LEFT JOIN subjects sub ON sub.id = eq.subject_id
             LEFT JOIN outcomes o ON o.id = eq.outcome_id
             WHERE ea.result_id = :result_id
             ORDER BY ea.base_q_no ASC",
            [':result_id' => (int) $result['id']]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $wrongRatio = (float) ($exam['wrong_penalty_ratio'] ?? 0.25);
        $subjectMap = [];
        $outcomeMap = [];
        $questionReport = [];
        $criticalMistakes = [];

        foreach ($ansRows as $a) {
            $baseQ = (int) $a['base_q_no'];
            $qa = $qStatsByBase[$baseQ] ?? null;
            $schoolCorrectPct = $qa ? (float) $qa['correct_pct'] : 0.0;
            $isCorr = $a['is_correct'] !== null ? ((int) $a['is_correct'] === 1) : null;
            $isCritical = ($isCorr !== true && $schoolCorrectPct >= 70.0);

            $item = [
                'q_no' => (int) $a['q_no'],
                'base_q_no' => $baseQ,
                'section_q_no' => $qa ? (int) ($qa['section_q_no'] ?? $baseQ) : $baseQ,
                'subject_name' => $a['subject_name'],
                'outcome_code' => $a['outcome_code'],
                'outcome_title' => $a['outcome_title'],
                'marked_option' => $a['marked_option'],
                'correct_option' => $a['correct_option'],
                'state' => $a['state'],
                'is_correct' => $isCorr,
                'school_correct_pct' => $schoolCorrectPct,
                'is_critical_mistake' => $isCritical,
            ];
            $questionReport[] = $item;
            if ($isCritical) {
                $criticalMistakes[] = $item;
            }

            $sub = (string) $a['subject_name'];
            if (!isset($subjectMap[$sub])) {
                $subjectMap[$sub] = ['subject_name' => $sub, 'correct' => 0, 'wrong' => 0, 'blank' => 0, 'total' => 0];
            }
            $subjectMap[$sub]['total']++;
            if ($isCorr === true) $subjectMap[$sub]['correct']++;
            elseif ($isCorr === false) $subjectMap[$sub]['wrong']++;
            else $subjectMap[$sub]['blank']++;

            if (!empty($a['outcome_code'])) {
                $oc = (string) $a['outcome_code'];
                if (!isset($outcomeMap[$oc])) {
                    $outcomeMap[$oc] = [
                        'outcome_code' => $oc,
                        'outcome_title' => $a['outcome_title'],
                        'subject_name' => $sub,
                        'correct' => 0,
                        'total' => 0,
                    ];
                }
                $outcomeMap[$oc]['total']++;
                if ($isCorr === true) $outcomeMap[$oc]['correct']++;
            }
        }

        // Compute class average net per subject for radar comparison
        $classAvgSubRows = $this->db->query(
            "SELECT COALESCE(sub.name, 'Genel') AS subject_name,
                    COUNT(DISTINCT er.id) AS st_cnt,
                    SUM(CASE WHEN ea.is_correct = 1 THEN 1 ELSE 0 END) AS c_cnt,
                    SUM(CASE WHEN ea.is_correct = 0 THEN 1 ELSE 0 END) AS w_cnt
             FROM exam_answers ea
             INNER JOIN exam_results er ON er.id = ea.result_id
             INNER JOIN exam_questions eq ON eq.exam_id = er.exam_id AND eq.booklet_id = er.booklet_id AND eq.q_no = ea.q_no
             LEFT JOIN subjects sub ON sub.id = eq.subject_id
             WHERE er.school_id = :school_id AND er.exam_id = :exam_id
             GROUP BY subject_name",
            [':school_id' => $schoolId, ':exam_id' => $examId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $schoolAvgNetBySub = [];
        foreach ($classAvgSubRows as $cs) {
            $cnt = max(1, (int) $cs['st_cnt']);
            $net = ((int) $cs['c_cnt'] - ((int) $cs['w_cnt'] * $wrongRatio)) / $cnt;
            $schoolAvgNetBySub[(string) $cs['subject_name']] = round($net, 2);
        }

        $subjects = [];
        foreach ($subjectMap as $sub => $sData) {
            $net = round($sData['correct'] - ($sData['wrong'] * $wrongRatio), 2);
            $subjects[] = [
                'subject_name' => $sub,
                'correct' => $sData['correct'],
                'wrong' => $sData['wrong'],
                'blank' => $sData['blank'],
                'total' => $sData['total'],
                'net' => $net,
                'school_avg_net' => $schoolAvgNetBySub[$sub] ?? 0,
                'success_pct' => round(($sData['correct'] / max(1, $sData['total'])) * 100, 1),
            ];
        }

        $weakOutcomes = [];
        foreach ($outcomeMap as $o) {
            $pct = round(($o['correct'] / max(1, $o['total'])) * 100, 1);
            if ($pct < 70.0) {
                $weakOutcomes[] = array_merge($o, ['mastery_pct' => $pct]);
            }
        }
        usort($weakOutcomes, static fn ($a, $b) => $a['mastery_pct'] <=> $b['mastery_pct']);

        // Sort critical mistakes by highest class accuracy first (easiest questions missed = highest ROI)
        usort($criticalMistakes, static fn ($a, $b) => $b['school_correct_pct'] <=> $a['school_correct_pct']);

        $trend = $this->studentTrend($studentId);
        $target = $this->db->get('student_targets', '*', [
            'school_id' => $schoolId,
            'student_id' => $studentId,
            'exam_type' => $exam['exam_type'],
        ]);

        $comments = $this->commentEngine->generateStudentComments($result, $trend, $criticalMistakes, $weakOutcomes);

        return [
            'exam' => [
                'id' => (int) $exam['id'],
                'name' => $exam['name'],
                'exam_type' => $exam['exam_type'],
                'exam_date' => $exam['exam_date'],
                'question_count' => (int) $exam['question_count'],
                'wrong_penalty_ratio' => $wrongRatio,
            ],
            'student' => [
                'id' => (int) $result['student_id'],
                'student_no' => $result['student_no'],
                'full_name' => trim($result['name'] . ' ' . $result['surname']),
                'class_label' => $result['class_label'],
                'booklet_code' => $result['booklet_code'],
            ],
            'summary' => [
                'result_id' => (int) $result['id'],
                'correct' => (int) $result['correct_count'],
                'wrong' => (int) $result['wrong_count'],
                'blank' => (int) $result['blank_count'],
                'net' => (float) $result['net'],
                'open_ended_score' => (float) $result['open_ended_score'],
                'score' => (float) $result['score'],
                'rank_school' => (int) $result['rank_school'],
                'rank_class' => $result['rank_class'] !== null ? (int) $result['rank_class'] : null,
                'percentile' => (float) $result['percentile'],
            ],
            'subjects' => $subjects,
            'questions' => $questionReport,
            'critical_mistakes' => $criticalMistakes,
            'weak_outcomes' => $weakOutcomes,
            'trend' => $trend,
            'target' => is_array($target) ? $target : null,
            'comments' => $comments,
        ];
    }

    /**
     * Growth trend across all exams for a given student.
     */
    public function studentTrend(int $studentId): array
    {
        $schoolId = $this->context->requireSchoolId();
        $rows = $this->db->query(
            'SELECT e.id AS exam_id, e.name AS exam_name, e.exam_type, e.exam_date,
                    er.net, er.score, er.rank_school, er.percentile
             FROM exam_results er
             INNER JOIN exams e ON e.id = er.exam_id
             WHERE er.school_id = :school_id AND er.student_id = :student_id
             ORDER BY e.exam_date ASC, e.id ASC',
            [':school_id' => $schoolId, ':student_id' => $studentId]
        )->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        return array_map(static fn ($r) => [
            'exam_id' => (int) $r['exam_id'],
            'exam_name' => $r['exam_name'],
            'exam_type' => $r['exam_type'],
            'exam_date' => $r['exam_date'],
            'net' => (float) $r['net'],
            'score' => (float) $r['score'],
            'rank_school' => $r['rank_school'] !== null ? (int) $r['rank_school'] : null,
            'percentile' => $r['percentile'] !== null ? (float) $r['percentile'] : null,
        ], $rows);
    }

    /**
     * 7.5 Multi-exam comparison & combined student report card.
     */
    public function combinedExamsReport(array $examIds): array
    {
        $schoolId = $this->context->requireSchoolId();
        $ids = array_values(array_unique(array_filter(array_map('intval', $examIds), static fn ($v) => $v > 0)));
        if (empty($ids)) {
            return ['exams' => [], 'students' => []];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $params = array_merge([$schoolId], $ids);

        $examsStmt = $this->db->pdo->prepare(
            "SELECT id, name, exam_type, exam_date FROM exams WHERE school_id = ? AND id IN ({$placeholders}) ORDER BY exam_date ASC"
        );
        $examsStmt->execute($params);
        $exams = $examsStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

        $resStmt = $this->db->pdo->prepare(
            "SELECT er.exam_id, er.student_id, er.net, er.score,
                    s.student_no, s.name, s.surname,
                    COALESCE(CONCAT(c.grade, '-', c.section), 'Sınıfsız') AS class_label
             FROM exam_results er
             INNER JOIN students s ON s.id = er.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             WHERE er.school_id = ? AND er.exam_id IN ({$placeholders})"
        );
        $resStmt->execute($params);

        $byStudent = [];
        foreach ($resStmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $sid = (int) $r['student_id'];
            if (!isset($byStudent[$sid])) {
                $byStudent[$sid] = [
                    'student_id' => $sid,
                    'student_no' => $r['student_no'],
                    'full_name' => trim($r['name'] . ' ' . $r['surname']),
                    'class_label' => $r['class_label'],
                    'exams' => [],
                    'score_sum' => 0.0,
                    'net_sum' => 0.0,
                    'exam_count' => 0,
                ];
            }
            $byStudent[$sid]['exams'][(int) $r['exam_id']] = [
                'net' => (float) $r['net'],
                'score' => (float) $r['score'],
            ];
            $byStudent[$sid]['score_sum'] += (float) $r['score'];
            $byStudent[$sid]['net_sum'] += (float) $r['net'];
            $byStudent[$sid]['exam_count']++;
        }

        $students = [];
        foreach ($byStudent as $st) {
            $cnt = max(1, $st['exam_count']);
            $students[] = [
                'student_id' => $st['student_id'],
                'student_no' => $st['student_no'],
                'full_name' => $st['full_name'],
                'class_label' => $st['class_label'],
                'exam_count' => $st['exam_count'],
                'avg_score' => round($st['score_sum'] / $cnt, 2),
                'avg_net' => round($st['net_sum'] / $cnt, 2),
                'exams' => $st['exams'],
            ];
        }
        usort($students, static fn ($a, $b) => $b['avg_score'] <=> $a['avg_score']);

        return ['exams' => $exams, 'students' => $students];
    }

    private function requireExam(int $examId, int $schoolId): array
    {
        $exam = $this->db->get('exams', '*', ['id' => $examId, 'school_id' => $schoolId]);
        if (!$exam) {
            throw new \RuntimeException('Sinav bulunamadi.', 404);
        }
        return $exam;
    }

    private function getCache(int $examId, string $key): ?array
    {
        $row = $this->db->get('analysis_cache', 'payload_json', [
            'exam_id' => $examId,
            'cache_key' => $key,
        ]);
        if (!is_string($row) || $row === '') {
            return null;
        }
        $decoded = json_decode($row, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function putCache(int $schoolId, int $examId, string $key, array $payload): void
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->db->pdo->prepare(
            'INSERT INTO analysis_cache (school_id, exam_id, cache_key, payload_json, calculated_at)
             VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE payload_json = VALUES(payload_json), calculated_at = NOW()'
        )->execute([$schoolId, $examId, $key, $json]);
    }

    private function difficultyLabel(float $p): string
    {
        if ($p < 0.20) return 'Çok Zor';
        if ($p < 0.40) return 'Zor';
        if ($p <= 0.60) return 'Orta';
        if ($p <= 0.80) return 'Kolay';
        return 'Çok Kolay';
    }

    private function discriminationLabel(float $d): string
    {
        if ($d < 0) return 'Negatif (Sorunlu)';
        if ($d < 0.20) return 'Zayıf';
        if ($d < 0.30) return 'Orta';
        if ($d < 0.40) return 'İyi';
        return 'Çok İyi';
    }

    private function reliabilityLabel(float $kr20): string
    {
        if ($kr20 >= 0.85) return 'Yüksek Güvenilirlik';
        if ($kr20 >= 0.70) return 'İyi Güvenilirlik';
        if ($kr20 >= 0.50) return 'Orta Güvenilirlik';
        return 'Düşük Güvenilirlik';
    }
}
