<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\RequestContext;
use App\Core\Response;
use App\Repositories\SchoolRepository;
use App\Repositories\StudentRepository;
use App\Repositories\TeacherAssignmentRepository;
use Medoo\Medoo;

final class DashboardController
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly SchoolRepository $schools,
        private readonly StudentRepository $students,
        private readonly TeacherAssignmentRepository $teacherAssignments
    ) {
    }

    public function summary(Request $request): Response
    {
        $role = $this->context->role();
        $schoolId = $this->context->schoolId();

        if ($role === 'super_admin' && $schoolId === null) {
            $schoolList = $this->schools->listActive();
            $activeCount = 0;
            $expiringCount = 0;
            $expiredCount = 0;
            foreach ($schoolList as &$s) {
                $s = array_merge($s, SchoolRepository::evaluateLicense($s));
                if ($s['license_status'] === 'active') {
                    $activeCount++;
                } elseif ($s['license_status'] === 'expiring_soon') {
                    $expiringCount++;
                } else {
                    $expiredCount++;
                }
            }
            unset($s);

            return Response::ok([
                'scope' => 'system',
                'stats' => [
                    'schools_count' => count($schoolList),
                    'active_schools_count' => $activeCount,
                    'expiring_schools_count' => $expiringCount,
                    'expired_schools_count' => $expiredCount,
                    'users_count' => (int) $this->db->count('users'),
                    'students_count' => (int) $this->db->count('students'),
                    'exams_count' => (int) $this->db->count('exams'),
                ],
                'schools' => $schoolList,
                'recent_exams' => [],
                'alerts' => [],
            ]);
        }

        $schoolId = $this->context->requireSchoolId();
        $school = $this->schools->findById($schoolId, [
            'id',
            'name',
            'city',
            'is_active',
            'license_starts_at',
            'license_expires_at',
            'license_plan',
        ]);
        if ($school) {
            $school = array_merge($school, SchoolRepository::evaluateLicense($school));
        }

        // Student Portal Dashboard
        if ($role === 'student') {
            $me = $this->students->findByUserId((int) $this->context->userId());
            $myExams = $me ? $this->students->listExamsForStudents([(int) $me['id']]) : [];
            $scores = array_column($myExams, 'score');
            $nets = array_column($myExams, 'net');

            return Response::ok([
                'scope' => 'student',
                'school' => $school,
                'student' => $me,
                'linked_students' => $me ? [$me] : [],
                'student_exams' => $myExams,
                'recent_exams' => $myExams,
                'stats' => [
                    'exams_count' => count($myExams),
                    'avg_score' => count($scores) ? round(array_sum($scores) / count($scores), 2) : 0,
                    'avg_net' => count($nets) ? round(array_sum($nets) / count($nets), 2) : 0,
                    'best_score' => count($scores) ? round(max($scores), 2) : 0,
                ],
                'alerts' => [],
            ]);
        }

        // Parent Portal Dashboard (supports 1 or multiple linked children!)
        if ($role === 'parent') {
            $children = $this->students->findForParentUser((int) $this->context->userId());
            $childIds = array_map(static fn (array $c): int => (int) $c['id'], $children);
            $allChildExams = $this->students->listExamsForStudents($childIds);

            $examsByChild = [];
            foreach ($allChildExams as $ex) {
                $examsByChild[(int) $ex['student_id']][] = $ex;
            }
            foreach ($children as &$ch) {
                $cExams = $examsByChild[(int) $ch['id']] ?? [];
                $cScores = array_column($cExams, 'score');
                $ch['exams_count'] = count($cExams);
                $ch['latest_score'] = isset($cExams[0]) ? $cExams[0]['score'] : null;
                $ch['latest_net'] = isset($cExams[0]) ? $cExams[0]['net'] : null;
                $ch['avg_score'] = count($cScores) ? round(array_sum($cScores) / count($cScores), 2) : null;
            }
            unset($ch);

            return Response::ok([
                'scope' => 'parent',
                'school' => $school,
                'linked_students' => $children,
                'student_exams' => $allChildExams,
                'recent_exams' => $allChildExams,
                'stats' => [
                    'children_count' => count($children),
                    'exams_count' => count($allChildExams),
                ],
                'alerts' => [],
            ]);
        }

        // School Admin & Teacher Dashboard
        $stats = [
            'students_count' => $this->students->count(),
            'classes_count' => (int) $this->db->count('classes', ['school_id' => $schoolId]),
            'exams_count' => (int) $this->db->count('exams', ['school_id' => $schoolId]),
            'pending_reviews' => (int) $this->db->count('exam_results', ['school_id' => $schoolId, 'needs_review' => 1]),
        ];

        $recentExams = $this->db->select('exams', [
            'id', 'name', 'exam_type', 'exam_date', 'question_count', 'status', 'created_at'
        ], [
            'school_id' => $schoolId,
            'ORDER' => ['exam_date' => 'DESC', 'id' => 'DESC'],
            'LIMIT' => 6,
        ]) ?: [];

        $alerts = [];
        if ($stats['pending_reviews'] > 0) {
            $alerts[] = [
                'type' => 'warning',
                'message' => "{$stats['pending_reviews']} optik form dogrulama bekliyor.",
            ];
        }
        if ($school && ($school['license_status'] ?? '') === 'expiring_soon') {
            $alerts[] = [
                'type' => 'warning',
                'message' => "Okul lisans suresinin dolmasina {$school['license_days_left']} gun kaldi.",
            ];
        }

        $assignedClasses = [];
        $assignedStudentsCount = 0;
        if ($role === 'teacher') {
            $teacherId = (int) $this->context->userId();
            $assignedClasses = $this->teacherAssignments->getAssignedClassesDetailed($teacherId);
            $assignedIds = array_column($assignedClasses, 'id');
            if (!empty($assignedIds)) {
                $assignedStudentsCount = (int) $this->db->count('students', [
                    'school_id' => $schoolId,
                    'class_id' => $assignedIds,
                ]);
            }
            $stats['assigned_classes_count'] = count($assignedClasses);
            $stats['assigned_students_count'] = $assignedStudentsCount;
        }

        return Response::ok([
            'scope' => $role === 'teacher' ? 'teacher' : 'school',
            'school' => $school,
            'stats' => $stats,
            'recent_exams' => $recentExams,
            'alerts' => $alerts,
            'assigned_classes' => $assignedClasses,
            'linked_students' => [],
        ]);
    }

    /**
     * Tenant-scoped student listing preview (also verified in Phase 1 multi-tenant tests).
     */
    public function schoolStudentsPreview(Request $request): Response
    {
        $where = ['ORDER' => ['student_no' => 'ASC'], 'LIMIT' => 50];
        if ($this->context->role() === 'teacher') {
            $assignedIds = $this->teacherAssignments->getAssignedClassIds((int) $this->context->userId());
            if (empty($assignedIds)) {
                return Response::ok([], ['count' => 0]);
            }
            $where['class_id'] = $assignedIds;
        }
        $rows = $this->students->findAll(
            ['id', 'school_id', 'student_no', 'name', 'surname', 'class_id'],
            $where
        );
        return Response::ok($rows, ['count' => count($rows)]);
    }
}
