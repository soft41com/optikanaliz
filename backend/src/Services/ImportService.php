<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\PhoneNormalizer;
use App\Core\RequestContext;
use App\Repositories\AcademicYearRepository;
use App\Repositories\ClassRepository;
use App\Repositories\OutcomeRepository;
use App\Repositories\StudentRepository;
use App\Repositories\SubjectRepository;
use App\Repositories\UserRepository;
use Medoo\Medoo;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

final class ImportService
{
    public function __construct(
        private readonly Medoo $db,
        private readonly RequestContext $context,
        private readonly AcademicYearRepository $years,
        private readonly ClassRepository $classes,
        private readonly SubjectRepository $subjects,
        private readonly OutcomeRepository $outcomes,
        private readonly StudentRepository $students,
        private readonly UserRepository $users,
        private readonly AuditService $audit
    ) {
    }

    /**
     * Generates a downloadable .xlsx template binary for students, classes, or teachers.
     */
    public function generateTemplateXlsx(string $type): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        if ($type === 'students') {
            $sheet->setTitle('Ogrenciler');
            $headers = ['ogrenci_no', 'ad', 'soyad', 'sinif', 'sube', 'dogum_yili', 'ogrenci_tel', 'veli1_tel', 'veli2_tel'];
            $sample = ['20261001', 'Ahmet', 'Yilmaz', '12', 'A', '2009', '05001112233', '05002223344', ''];
        } elseif ($type === 'classes') {
            $sheet->setTitle('Siniflar');
            $headers = ['sinif', 'sube'];
            $sample = ['10', 'A'];
        } elseif ($type === 'subjects') {
            $sheet->setTitle('Dersler');
            $headers = ['ders_adi', 'ders_kodu'];
            $sample = ['Fizik', 'FIZ'];
        } elseif ($type === 'outcomes') {
            $sheet->setTitle('Kazanimlar');
            $headers = ['ders_kodu', 'sinif', 'kazanim_kodu', 'kazanim_aciklamasi'];
            $schoolSubjects = $this->subjects->listAll();
            $sampleCode = !empty($schoolSubjects) ? (string) $schoolSubjects[0]['code'] : 'MAT';
            $sample = [$sampleCode, '12', 'M.12.3.1', 'Turev kavramini aciklar ve problem cozumunde kullanir.'];
        } elseif ($type === 'teachers') {
            $sheet->setTitle('Ogretmenler');
            $headers = ['ad', 'soyad', 'telefon', 'gecici_parola', 'email'];
            $sample = ['Merve', 'Yildiz', '05003334455', 'Ogretmen123!', ''];
        } else {
            throw new HttpException('INVALID_IMPORT_TYPE', 'Gecersiz ice aktarma turu. (students, classes, subjects, outcomes, teachers)', 400);
        }

        $sheet->fromArray($headers, null, 'A1');
        $sheet->fromArray($sample, null, 'A2');

        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        return (string) ob_get_clean();
    }

    /**
     * Parses an uploaded Excel/CSV file and validates each row, returning a structured preview.
     *
     * @return array{type: string, total_rows: int, valid_count: int, error_count: int, rows: array}
     */
    public function previewFile(string $type, string $filePath): array
    {
        if (!in_array($type, ['students', 'classes', 'subjects', 'outcomes', 'teachers'], true)) {
            throw new HttpException('INVALID_IMPORT_TYPE', 'Gecersiz ice aktarma turu.', 400);
        }

        try {
            $spreadsheet = IOFactory::load($filePath);
        } catch (\Throwable $e) {
            throw new HttpException('INVALID_SPREADSHEET', 'Excel/CSV dosyasi okunamadi: ' . $e->getMessage(), 422);
        }

        $rawRows = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        if (count($rawRows) < 2) {
            throw new HttpException('EMPTY_FILE', 'Dosyada baslik satirindan sonra aktarilacak veri bulunamadi.', 422);
        }

        $headers = array_map(
            static fn ($h) => strtolower(trim((string) $h)),
            array_shift($rawRows)
        );

        $rows = [];
        $validCount = 0;
        $errorCount = 0;
        $seenKeys = [];

        foreach ($rawRows as $idx => $values) {
            $rowNum = $idx + 2;
            $nonEmpty = array_filter($values, static fn ($v) => trim((string) $v) !== '');
            if (empty($nonEmpty)) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $colIdx => $key) {
                if ($key !== '') {
                    $assoc[$key] = isset($values[$colIdx]) ? trim((string) $values[$colIdx]) : '';
                }
            }

            $result = match ($type) {
                'students' => $this->validateStudentRow($assoc, $seenKeys),
                'classes' => $this->validateClassRow($assoc, $seenKeys),
                'subjects' => $this->validateSubjectRow($assoc, $seenKeys),
                'outcomes' => $this->validateOutcomeRow($assoc, $seenKeys),
                'teachers' => $this->validateTeacherRow($assoc, $seenKeys),
            };

            $isValid = empty($result['errors']);
            if ($isValid) {
                $validCount++;
            } else {
                $errorCount++;
            }

            $rows[] = [
                'row' => $rowNum,
                'valid' => $isValid,
                'data' => $result['normalized'],
                'errors' => $result['errors'],
            ];
        }

        return [
            'type' => $type,
            'total_rows' => count($rows),
            'valid_count' => $validCount,
            'error_count' => $errorCount,
            'rows' => $rows,
        ];
    }

    /**
     * Commits validated rows into the database within a transaction.
     *
     * @return array{inserted: int, updated: int, skipped: int}
     */
    public function commitRows(string $type, array $rows, string $ip): array
    {
        if (!in_array($type, ['students', 'classes', 'subjects', 'outcomes', 'teachers'], true)) {
            throw new HttpException('INVALID_IMPORT_TYPE', 'Gecersiz ice aktarma turu.', 400);
        }

        $schoolId = $this->context->requireSchoolId();
        $currentYear = $this->years->findCurrent();
        if (!$currentYear && in_array($type, ['students', 'classes'], true)) {
            throw new HttpException('NO_ACTIVE_YEAR', 'Once aktif bir egitim-ogretim yili tanimlanmalidir.', 422);
        }
        $yearId = $currentYear ? (int) $currentYear['id'] : 0;

        $inserted = 0;
        $updated = 0;
        $skipped = 0;

        $pdo = $this->db->pdo;
        $pdo->beginTransaction();
        try {
            $seenKeys = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    $skipped++;
                    continue;
                }

                if ($type === 'classes') {
                    $check = $this->validateClassRow($row, $seenKeys);
                    if (!empty($check['errors'])) {
                        $skipped++;
                        continue;
                    }
                    $d = $check['normalized'];
                    $existing = $this->classes->findByGradeSection($yearId, $d['grade'], $d['section']);
                    if ($existing) {
                        $skipped++;
                        continue;
                    }
                    $this->classes->insert([
                        'school_id' => $schoolId,
                        'academic_year_id' => $yearId,
                        'grade' => $d['grade'],
                        'section' => $d['section'],
                    ]);
                    $inserted++;
                } elseif ($type === 'subjects') {
                    $check = $this->validateSubjectRow($row, $seenKeys);
                    if (!empty($check['errors'])) {
                        $skipped++;
                        continue;
                    }
                    $d = $check['normalized'];
                    $existing = $this->subjects->findByCode($d['code']);
                    if ($existing) {
                        if ((string) $existing['name'] !== $d['name']) {
                            $this->subjects->updateById((int) $existing['id'], ['name' => $d['name']]);
                            $updated++;
                        } else {
                            $skipped++;
                        }
                        continue;
                    }
                    $this->subjects->insert([
                        'school_id' => $schoolId,
                        'name' => $d['name'],
                        'code' => $d['code'],
                    ]);
                    $inserted++;
                } elseif ($type === 'outcomes') {
                    $check = $this->validateOutcomeRow($row, $seenKeys);
                    if (!empty($check['errors'])) {
                        $skipped++;
                        continue;
                    }
                    $d = $check['normalized'];
                    $existing = $this->outcomes->findOne('*', ['code' => $d['code']]);
                    if ($existing) {
                        if (
                            (int) $existing['subject_id'] !== $d['subject_id']
                            || (int) $existing['grade'] !== $d['grade']
                            || (string) $existing['title'] !== $d['title']
                        ) {
                            $this->outcomes->updateById((int) $existing['id'], [
                                'subject_id' => $d['subject_id'],
                                'grade' => $d['grade'],
                                'title' => $d['title'],
                            ]);
                            $updated++;
                        } else {
                            $skipped++;
                        }
                        continue;
                    }
                    $this->outcomes->insert([
                        'school_id' => $schoolId,
                        'subject_id' => $d['subject_id'],
                        'grade' => $d['grade'],
                        'code' => $d['code'],
                        'title' => $d['title'],
                    ]);
                    $inserted++;
                } elseif ($type === 'students') {
                    $check = $this->validateStudentRow($row, $seenKeys);
                    if (!empty($check['errors'])) {
                        $skipped++;
                        continue;
                    }
                    $d = $check['normalized'];
                    $classId = null;
                    if ($d['grade'] !== null && $d['section'] !== '') {
                        $cls = $this->classes->findByGradeSection($yearId, $d['grade'], $d['section']);
                        if (!$cls) {
                            $classId = $this->classes->insert([
                                'school_id' => $schoolId,
                                'academic_year_id' => $yearId,
                                'grade' => $d['grade'],
                                'section' => $d['section'],
                            ]);
                        } else {
                            $classId = (int) $cls['id'];
                        }
                    }

                    $existing = $this->students->findByStudentNo($d['student_no']);
                    if ($existing) {
                        $this->students->updateById((int) $existing['id'], [
                            'name' => $d['name'],
                            'surname' => $d['surname'],
                            'class_id' => $classId ?? $existing['class_id'],
                            'birth_year' => $d['birth_year'] ?? $existing['birth_year'],
                            'phone_student' => $d['phone_student'] ?? $existing['phone_student'],
                            'phone_parent1' => $d['phone_parent1'] ?? $existing['phone_parent1'],
                            'phone_parent2' => $d['phone_parent2'] ?? $existing['phone_parent2'],
                        ]);
                        $updated++;
                    } else {
                        $this->students->insert([
                            'school_id' => $schoolId,
                            'student_no' => $d['student_no'],
                            'name' => $d['name'],
                            'surname' => $d['surname'],
                            'class_id' => $classId,
                            'birth_year' => $d['birth_year'],
                            'phone_student' => $d['phone_student'],
                            'phone_parent1' => $d['phone_parent1'],
                            'phone_parent2' => $d['phone_parent2'],
                        ]);
                        $inserted++;
                    }
                } elseif ($type === 'teachers') {
                    $check = $this->validateTeacherRow($row, $seenKeys);
                    if (!empty($check['errors'])) {
                        $skipped++;
                        continue;
                    }
                    $d = $check['normalized'];
                    if ($d['phone'] !== null && $this->users->hasStaffOrStudentPhoneInSchool($schoolId, $d['phone'])) {
                        $skipped++;
                        continue;
                    }
                    if ($d['email'] !== null && $this->users->findByEmail($d['email'])) {
                        $skipped++;
                        continue;
                    }
                    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
                    $this->db->insert('users', [
                        'school_id' => $schoolId,
                        'role' => 'teacher',
                        'name' => $d['name'],
                        'surname' => $d['surname'],
                        'email' => $d['email'],
                        'phone' => $d['phone'],
                        'password_hash' => password_hash($d['password'], $algo),
                        'is_active' => 1,
                    ]);
                    $inserted++;
                }
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        $this->audit->record('import.commit', $type, null, null, [
            'inserted' => $inserted,
            'updated' => $updated,
            'skipped' => $skipped,
        ], $ip);

        return ['inserted' => $inserted, 'updated' => $updated, 'skipped' => $skipped];
    }

    private function validateStudentRow(array $raw, array &$seenKeys): array
    {
        $errors = [];
        $studentNo = trim((string) ($raw['ogrenci_no'] ?? $raw['student_no'] ?? ''));
        $name = trim((string) ($raw['ad'] ?? $raw['name'] ?? ''));
        $surname = trim((string) ($raw['soyad'] ?? $raw['surname'] ?? ''));
        $gradeRaw = trim((string) ($raw['sinif'] ?? $raw['grade'] ?? ''));
        $section = strtoupper(trim((string) ($raw['sube'] ?? $raw['section'] ?? '')));
        $birthYearRaw = trim((string) ($raw['dogum_yili'] ?? $raw['birth_year'] ?? ''));

        if ($studentNo === '' || !preg_match('/^[A-Za-z0-9\-]{2,32}$/', $studentNo)) {
            $errors[] = 'Gecerli bir ogrenci numarasi zorunludur.';
        } elseif (isset($seenKeys[$studentNo])) {
            $errors[] = 'Dosya icinde mukerrer ogrenci numarasi.';
        } else {
            $seenKeys[$studentNo] = true;
        }

        if ($name === '') {
            $errors[] = 'Ad alani bos olamaz.';
        }
        if ($surname === '') {
            $errors[] = 'Soyad alani bos olamaz.';
        }

        $grade = null;
        if ($gradeRaw !== '') {
            if (!ctype_digit($gradeRaw) || (int) $gradeRaw < 1 || (int) $gradeRaw > 13) {
                $errors[] = 'Sinif 1-13 arasinda tam sayi olmalidir.';
            } else {
                $grade = (int) $gradeRaw;
            }
        }

        $birthYear = null;
        if ($birthYearRaw !== '') {
            if (!ctype_digit($birthYearRaw) || (int) $birthYearRaw < 1980 || (int) $birthYearRaw > 2025) {
                $errors[] = 'Dogum yili gecersiz.';
            } else {
                $birthYear = (int) $birthYearRaw;
            }
        }

        $phoneStudentRaw = (string) ($raw['ogrenci_tel'] ?? $raw['phone_student'] ?? '');
        $phoneParent1Raw = (string) ($raw['veli1_tel'] ?? $raw['phone_parent1'] ?? '');
        $phoneParent2Raw = (string) ($raw['veli2_tel'] ?? $raw['phone_parent2'] ?? '');

        $phoneStudent = PhoneNormalizer::normalize($phoneStudentRaw);
        $phoneParent1 = PhoneNormalizer::normalize($phoneParent1Raw);
        $phoneParent2 = PhoneNormalizer::normalize($phoneParent2Raw);

        if (trim($phoneStudentRaw) !== '' && $phoneStudent === null) {
            $errors[] = 'Ogrenci telefonu gecersiz (05XXXXXXXXX formati beklenir).';
        }
        if (trim($phoneParent1Raw) !== '' && $phoneParent1 === null) {
            $errors[] = 'Veli 1 telefonu gecersiz (05XXXXXXXXX formati beklenir).';
        }
        if (trim($phoneParent2Raw) !== '' && $phoneParent2 === null) {
            $errors[] = 'Veli 2 telefonu gecersiz (05XXXXXXXXX formati beklenir).';
        }

        return [
            'normalized' => [
                'student_no' => $studentNo,
                'name' => $name,
                'surname' => $surname,
                'grade' => $grade,
                'section' => $section,
                'birth_year' => $birthYear,
                'phone_student' => $phoneStudent,
                'phone_parent1' => $phoneParent1,
                'phone_parent2' => $phoneParent2,
            ],
            'errors' => $errors,
        ];
    }

    private function validateClassRow(array $raw, array &$seenKeys): array
    {
        $errors = [];
        $gradeRaw = trim((string) ($raw['sinif'] ?? $raw['grade'] ?? ''));
        $section = strtoupper(trim((string) ($raw['sube'] ?? $raw['section'] ?? '')));

        $grade = null;
        if (!ctype_digit($gradeRaw) || (int) $gradeRaw < 1 || (int) $gradeRaw > 13) {
            $errors[] = 'Sinif 1-13 arasinda tam sayi olmalidir.';
        } else {
            $grade = (int) $gradeRaw;
        }
        if ($section === '' || mb_strlen($section) > 20) {
            $errors[] = 'Sube alani zorunludur (en fazla 20 karakter).';
        }
        $key = $grade . '-' . $section;
        if ($grade !== null && $section !== '') {
            if (isset($seenKeys[$key])) {
                $errors[] = 'Dosya icinde mukerrer sinif/sube.';
            }
            $seenKeys[$key] = true;
        }

        return [
            'normalized' => ['grade' => $grade, 'section' => $section],
            'errors' => $errors,
        ];
    }

    private function validateSubjectRow(array $raw, array &$seenKeys): array
    {
        $errors = [];
        $name = trim((string) ($raw['ders_adi'] ?? $raw['ad'] ?? $raw['name'] ?? ''));
        $code = strtoupper(trim((string) ($raw['ders_kodu'] ?? $raw['kod'] ?? $raw['code'] ?? '')));

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors[] = 'Ders adi zorunludur (2-120 karakter).';
        }
        if ($code === '' || mb_strlen($code) > 30) {
            $errors[] = 'Ders kodu zorunludur (en fazla 30 karakter).';
        } elseif (!preg_match('/^[A-Z0-9_\-]{1,30}$/', $code)) {
            $errors[] = 'Ders kodu yalnizca buyuk harf, rakam, tire veya alt cizgi icerebilir.';
        } elseif (isset($seenKeys[$code])) {
            $errors[] = 'Dosya icinde mukerrer ders kodu.';
        } else {
            $seenKeys[$code] = true;
        }

        return [
            'normalized' => ['name' => $name, 'code' => $code],
            'errors' => $errors,
        ];
    }

    private function validateOutcomeRow(array $raw, array &$seenKeys): array
    {
        $errors = [];
        $subjectRaw = trim((string) ($raw['ders_kodu'] ?? $raw['ders'] ?? $raw['subject_code'] ?? $raw['subject'] ?? ''));
        $gradeRaw = trim((string) ($raw['sinif'] ?? $raw['grade'] ?? ''));
        $code = strtoupper(trim((string) ($raw['kazanim_kodu'] ?? $raw['kod'] ?? $raw['code'] ?? '')));
        $title = trim((string) ($raw['kazanim_aciklamasi'] ?? $raw['aciklama'] ?? $raw['baslik'] ?? $raw['title'] ?? ''));

        $subjectId = isset($raw['subject_id']) && ctype_digit((string) $raw['subject_id']) ? (int) $raw['subject_id'] : null;
        $resolvedSubjectCode = strtoupper($subjectRaw);
        $resolvedSubjectName = '';

        $schoolSubjects = $this->subjects->listAll();
        if ($subjectId !== null) {
            $match = null;
            foreach ($schoolSubjects as $s) {
                if ((int) $s['id'] === $subjectId) {
                    $match = $s;
                    break;
                }
            }
            if ($match) {
                $resolvedSubjectCode = (string) $match['code'];
                $resolvedSubjectName = (string) $match['name'];
            } else {
                $subjectId = null;
            }
        }

        if ($subjectId === null) {
            if ($subjectRaw === '') {
                $errors[] = 'Ders kodu veya ders adi zorunludur.';
            } else {
                $needleUpper = strtoupper($subjectRaw);
                $needleLower = mb_strtolower($subjectRaw, 'UTF-8');
                foreach ($schoolSubjects as $s) {
                    if (
                        strtoupper((string) $s['code']) === $needleUpper
                        || mb_strtolower((string) $s['name'], 'UTF-8') === $needleLower
                    ) {
                        $subjectId = (int) $s['id'];
                        $resolvedSubjectCode = (string) $s['code'];
                        $resolvedSubjectName = (string) $s['name'];
                        break;
                    }
                }
                if ($subjectId === null) {
                    $errors[] = "'{$subjectRaw}' dersi okulunuzda bulunamadi (once Dersler sekmesinden ekleyin).";
                }
            }
        }

        $grade = null;
        if (!ctype_digit($gradeRaw) || (int) $gradeRaw < 1 || (int) $gradeRaw > 13) {
            $errors[] = 'Sinif 1-13 arasinda tam sayi olmalidir.';
        } else {
            $grade = (int) $gradeRaw;
        }

        if ($code === '' || mb_strlen($code) < 2 || mb_strlen($code) > 60) {
            $errors[] = 'Kazanim kodu zorunludur (2-60 karakter).';
        } elseif (isset($seenKeys[$code])) {
            $errors[] = 'Dosya icinde mukerrer kazanim kodu.';
        } else {
            $seenKeys[$code] = true;
        }

        if ($title === '' || mb_strlen($title) < 4 || mb_strlen($title) > 500) {
            $errors[] = 'Kazanim aciklamasi zorunludur (4-500 karakter).';
        }

        return [
            'normalized' => [
                'subject_id' => $subjectId,
                'subject_code' => $resolvedSubjectCode,
                'subject_name' => $resolvedSubjectName,
                'grade' => $grade,
                'code' => $code,
                'title' => $title,
            ],
            'errors' => $errors,
        ];
    }

    private function validateTeacherRow(array $raw, array &$seenKeys): array
    {
        $errors = [];
        $name = trim((string) ($raw['ad'] ?? $raw['name'] ?? ''));
        $surname = trim((string) ($raw['soyad'] ?? $raw['surname'] ?? ''));
        $emailRaw = strtolower(trim((string) ($raw['email'] ?? '')));
        $phoneRaw = trim((string) ($raw['telefon'] ?? $raw['phone'] ?? ''));
        $password = trim((string) ($raw['gecici_parola'] ?? $raw['password'] ?? 'Ogretmen123!'));
        $schoolId = $this->context->requireSchoolId();

        if ($name === '') {
            $errors[] = 'Ad alani zorunludur.';
        }
        if ($surname === '') {
            $errors[] = 'Soyad alani zorunludur.';
        }

        $phone = $phoneRaw !== '' ? PhoneNormalizer::normalize($phoneRaw) : null;
        if ($phoneRaw === '') {
            $errors[] = 'Telefon numarasi zorunludur (05XXXXXXXXX).';
        } elseif ($phone === null) {
            $errors[] = 'Telefon numarasi gecersiz (05XXXXXXXXX).';
        } elseif (isset($seenKeys['p:' . $phone])) {
            $errors[] = 'Dosya icinde mukerrer telefon numarasi.';
        } elseif ($this->users->hasStaffOrStudentPhoneInSchool($schoolId, $phone)) {
            $errors[] = 'Bu telefon numarasi bu kurumda zaten kayitli.';
        } else {
            $seenKeys['p:' . $phone] = true;
        }

        $email = null;
        if ($emailRaw !== '') {
            if (!filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'E-posta adresi gecersiz.';
            } elseif (isset($seenKeys['e:' . $emailRaw])) {
                $errors[] = 'Dosya icinde mukerrer e-posta.';
            } elseif ($this->users->findByEmail($emailRaw)) {
                $errors[] = 'Bu e-posta adresi sistemde zaten kayitli.';
            } else {
                $seenKeys['e:' . $emailRaw] = true;
                $email = $emailRaw;
            }
        }

        if (mb_strlen($password) < 6) {
            $errors[] = 'Gecici parola en az 6 karakter olmalidir.';
        }

        return [
            'normalized' => [
                'name' => $name,
                'surname' => $surname,
                'email' => $email,
                'phone' => $phone,
                'password' => $password,
            ],
            'errors' => $errors,
        ];
    }
}
