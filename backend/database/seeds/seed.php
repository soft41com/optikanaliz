<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$config = require dirname(__DIR__, 2) . '/config/app.php';
$dbFactory = require dirname(__DIR__, 2) . '/config/database.php';
$medoo = $dbFactory($config['db']);

$hashPassword = static function (string $plain): string {
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    return password_hash($plain, $algo);
};

echo "Ornek (tamamen sahte) veriler yukleniyor...\n";

// 1. Schools (2 schools to demonstrate and test multi-tenant isolation)
$schoolsData = [
    [
        'name' => 'Ornek Anadolu Lisesi',
        'city' => 'Ankara',
        'settings_json' => json_encode([
            'primaryColor' => '#2563eb',
            'accentColor' => '#0ea5e9',
            'schoolTitle' => 'Ornek Anadolu Lisesi',
            'kvkkText' => '6698 sayili KVKK kapsaminda sinav analiz verileri yalnizca egitim amaciyla islenir.',
        ], JSON_UNESCAPED_UNICODE),
    ],
    [
        'name' => 'Deneme Fen Lisesi',
        'city' => 'Izmir',
        'settings_json' => json_encode([
            'primaryColor' => '#059669',
            'accentColor' => '#14b8a6',
            'schoolTitle' => 'Deneme Fen Lisesi',
        ], JSON_UNESCAPED_UNICODE),
    ],
];

$schoolIds = [];
foreach ($schoolsData as $s) {
    $existing = $medoo->get('schools', 'id', ['name' => $s['name']]);
    if ($existing) {
        $schoolIds[] = (int) $existing;
    } else {
        $medoo->insert('schools', $s);
        $schoolIds[] = (int) $medoo->id();
    }
}

$school1Id = $schoolIds[0];
$school2Id = $schoolIds[1];

// 2. Academic Years
$yearIds = [];
foreach ($schoolIds as $idx => $sid) {
    $existing = $medoo->get('academic_years', 'id', ['school_id' => $sid, 'name' => '2026-2027']);
    if ($existing) {
        $yearIds[$sid] = (int) $existing;
    } else {
        $medoo->insert('academic_years', [
            'school_id' => $sid,
            'name' => '2026-2027',
            'start_date' => '2026-09-07',
            'end_date' => '2027-06-18',
            'is_current' => 1,
        ]);
        $yearIds[$sid] = (int) $medoo->id();
    }
}

// 3. Users (all 5 roles, completely synthetic credentials)
$demoPassword = $hashPassword('Demo1234!');
$usersSeed = [
    ['school_id' => null, 'role' => 'super_admin', 'name' => 'Sistem', 'surname' => 'Yoneticisi', 'email' => 'superadmin@optikanaliz.test', 'phone' => '+905000000001'],
    ['school_id' => $school1Id, 'role' => 'school_admin', 'name' => 'Aylin', 'surname' => 'Yilmaz', 'email' => 'mudur@ornekokul.test', 'phone' => '+905000000002'],
    ['school_id' => $school1Id, 'role' => 'teacher', 'name' => 'Kerem', 'surname' => 'Demir', 'email' => 'ogretmen@ornekokul.test', 'phone' => '+905000000003'],
    ['school_id' => $school1Id, 'role' => 'student', 'name' => 'Deniz', 'surname' => 'Kaya', 'email' => 'ogrenci@ornekokul.test', 'phone' => '+905000000004'],
    ['school_id' => $school1Id, 'role' => 'parent', 'name' => 'Selin', 'surname' => 'Kaya', 'email' => 'veli@ornekokul.test', 'phone' => '+905000000005'],
    // Second school users (for multi-tenant isolation verification)
    ['school_id' => $school2Id, 'role' => 'school_admin', 'name' => 'Murat', 'surname' => 'Aydin', 'email' => 'mudur@denemefen.test', 'phone' => '+905000000006'],
    ['school_id' => $school2Id, 'role' => 'teacher', 'name' => 'Ece', 'surname' => 'Celik', 'email' => 'ogretmen@denemefen.test', 'phone' => '+905000000007'],
];

$userIdsByEmail = [];
foreach ($usersSeed as $u) {
    $existing = $medoo->get('users', 'id', ['email' => $u['email']]);
    if ($existing) {
        $userIdsByEmail[$u['email']] = (int) $existing;
    } else {
        $u['password_hash'] = $demoPassword;
        $u['is_active'] = 1;
        $medoo->insert('users', $u);
        $userIdsByEmail[$u['email']] = (int) $medoo->id();
    }
}

// 4. Classes for School 1 and School 2
$classesSchool1 = [
    ['grade' => 12, 'section' => 'A'],
    ['grade' => 12, 'section' => 'B'],
    ['grade' => 11, 'section' => 'A'],
];
$class1Ids = [];
foreach ($classesSchool1 as $c) {
    $existing = $medoo->get('classes', 'id', [
        'school_id' => $school1Id,
        'academic_year_id' => $yearIds[$school1Id],
        'grade' => $c['grade'],
        'section' => $c['section'],
    ]);
    if ($existing) {
        $class1Ids[] = (int) $existing;
    } else {
        $medoo->insert('classes', [
            'school_id' => $school1Id,
            'academic_year_id' => $yearIds[$school1Id],
            'grade' => $c['grade'],
            'section' => $c['section'],
        ]);
        $class1Ids[] = (int) $medoo->id();
    }
}

$class2Id = $medoo->get('classes', 'id', [
    'school_id' => $school2Id,
    'academic_year_id' => $yearIds[$school2Id],
    'grade' => 12,
    'section' => 'A',
]);
if (!$class2Id) {
    $medoo->insert('classes', [
        'school_id' => $school2Id,
        'academic_year_id' => $yearIds[$school2Id],
        'grade' => 12,
        'section' => 'A',
    ]);
    $class2Id = (int) $medoo->id();
}

// 5. Subjects for School 1
$subjectsSeed = [
    ['name' => 'Turkce', 'code' => 'TRK'],
    ['name' => 'Matematik', 'code' => 'MAT'],
    ['name' => 'Fen Bilimleri', 'code' => 'FEN'],
    ['name' => 'Sosyal Bilimler', 'code' => 'SOS'],
];
$subjectIds = [];
foreach ($subjectsSeed as $sub) {
    $existing = $medoo->get('subjects', 'id', ['school_id' => $school1Id, 'code' => $sub['code']]);
    if ($existing) {
        $subjectIds[$sub['code']] = (int) $existing;
    } else {
        $medoo->insert('subjects', [
            'school_id' => $school1Id,
            'name' => $sub['name'],
            'code' => $sub['code'],
        ]);
        $subjectIds[$sub['code']] = (int) $medoo->id();
    }
}

// Assign teacher to 12-A and 12-B Mathematics
foreach ([$class1Ids[0], $class1Ids[1]] as $cid) {
    $exists = $medoo->has('teachers_classes_subjects', [
        'teacher_id' => $userIdsByEmail['ogretmen@ornekokul.test'],
        'class_id' => $cid,
        'subject_id' => $subjectIds['MAT'],
    ]);
    if (!$exists) {
        $medoo->insert('teachers_classes_subjects', [
            'school_id' => $school1Id,
            'teacher_id' => $userIdsByEmail['ogretmen@ornekokul.test'],
            'class_id' => $cid,
            'subject_id' => $subjectIds['MAT'],
        ]);
    }
}

// 6. Sample Outcomes (MEB style synthetic)
$outcomesSeed = [
    ['subject_id' => $subjectIds['MAT'], 'grade' => 12, 'code' => 'M.12.1.1', 'title' => 'Ustel ve logaritmik fonksiyonlarin ozelliklerini kullanarak problem cozer.'],
    ['subject_id' => $subjectIds['MAT'], 'grade' => 12, 'code' => 'M.12.2.1', 'title' => 'Diziler ve aritmetik/geometrik dizi toplamlarini hesaplar.'],
    ['subject_id' => $subjectIds['TRK'], 'grade' => 12, 'code' => 'T.12.1.1', 'title' => 'Paragrafta ana dusunce ve yardimci dusunceleri ayirt eder.'],
    ['subject_id' => $subjectIds['FEN'], 'grade' => 12, 'code' => 'F.12.1.1', 'title' => 'Duzgun cembersel hareket degiskenlerini iliskilendirir.'],
];
foreach ($outcomesSeed as $oc) {
    if (!$medoo->has('outcomes', ['school_id' => $school1Id, 'code' => $oc['code']])) {
        $medoo->insert('outcomes', array_merge(['school_id' => $school1Id], $oc));
    }
}

// 7. Synthetic Students (School 1 & School 2)
$studentsSchool1 = [
    ['student_no' => '20260001', 'name' => 'Deniz', 'surname' => 'Kaya', 'class_id' => $class1Ids[0], 'user_id' => $userIdsByEmail['ogrenci@ornekokul.test'], 'birth_year' => 2009, 'phone_student' => '+905001110001', 'phone_parent1' => '+905002220001'],
    ['student_no' => '20260002', 'name' => 'Emre', 'surname' => 'Sahin', 'class_id' => $class1Ids[0], 'user_id' => null, 'birth_year' => 2009, 'phone_student' => '+905001110002', 'phone_parent1' => '+905002220002'],
    ['student_no' => '20260003', 'name' => 'Zeynep', 'surname' => 'Arslan', 'class_id' => $class1Ids[0], 'user_id' => null, 'birth_year' => 2009, 'phone_student' => '+905001110003', 'phone_parent1' => '+905002220003'],
    ['student_no' => '20260004', 'name' => 'Can', 'surname' => 'Ozturk', 'class_id' => $class1Ids[1], 'user_id' => null, 'birth_year' => 2009, 'phone_student' => '+905001110004', 'phone_parent1' => '+905002220004'],
    ['student_no' => '20260005', 'name' => 'Elif', 'surname' => 'Koc', 'class_id' => $class1Ids[1], 'user_id' => null, 'birth_year' => 2009, 'phone_student' => '+905001110005', 'phone_parent1' => '+905002220005'],
];

$firstStudentId = null;
foreach ($studentsSchool1 as $idx => $st) {
    $existing = $medoo->get('students', 'id', ['school_id' => $school1Id, 'student_no' => $st['student_no']]);
    if ($existing) {
        if ($idx === 0) {
            $firstStudentId = (int) $existing;
        }
    } else {
        $medoo->insert('students', array_merge(['school_id' => $school1Id, 'kvkk_consent_at' => date('Y-m-d H:i:s')], $st));
        if ($idx === 0) {
            $firstStudentId = (int) $medoo->id();
        }
    }
}

// Link parent user (Selin Kaya) to Deniz Kaya & Emre Sahin (multi-child parent demo)
$secondStudentId = $medoo->get('students', 'id', ['school_id' => $school1Id, 'student_no' => '20260002']);
foreach (array_filter([$firstStudentId, $secondStudentId ? (int) $secondStudentId : null]) as $linkedSid) {
    if (!$medoo->has('parents', ['user_id' => $userIdsByEmail['veli@ornekokul.test'], 'student_id' => $linkedSid])) {
        $medoo->insert('parents', [
            'school_id' => $school1Id,
            'user_id' => $userIdsByEmail['veli@ornekokul.test'],
            'student_id' => $linkedSid,
            'relation' => 'Anne',
        ]);
    }
}

// School 2 Student (for isolation tests)
if (!$medoo->has('students', ['school_id' => $school2Id, 'student_no' => '99990001'])) {
    $medoo->insert('students', [
        'school_id' => $school2Id,
        'student_no' => '99990001',
        'name' => 'Bora',
        'surname' => 'Yildiz',
        'class_id' => $class2Id,
        'birth_year' => 2009,
        'phone_parent1' => '+905009990001',
        'kvkk_consent_at' => date('Y-m-d H:i:s'),
    ]);
}

// 8. Default Standard 100-Question Form Template (system template)
if (!$medoo->has('form_templates', ['code' => 'std-100q-v1'])) {
    $templateDef = [
        'id' => 'std-100q-v1',
        'name' => 'Standart 100 Soru Formu (A4)',
        'page' => ['width' => 210, 'height' => 297, 'unit' => 'mm'],
        'anchors' => [
            ['id' => 'TL', 'x' => 10, 'y' => 10, 'size' => 8],
            ['id' => 'TR', 'x' => 200, 'y' => 10, 'size' => 8],
            ['id' => 'BL', 'x' => 10, 'y' => 287, 'size' => 8],
            ['id' => 'BR', 'x' => 200, 'y' => 287, 'size' => 8],
        ],
        'fields' => [
            [
                'type' => 'student_no',
                'label' => 'Ogrenci Numarasi',
                'digits' => 8,
                'origin' => ['x' => 20, 'y' => 36],
                'bubbleRadius' => 2.1,
                'bubbleGap' => ['x' => 6.2, 'y' => 5.6],
            ],
            [
                'type' => 'booklet',
                'label' => 'Kitapcik Turu',
                'options' => ['A', 'B', 'C', 'D'],
                'origin' => ['x' => 84, 'y' => 42],
                'bubbleRadius' => 2.3,
                'bubbleGap' => ['x' => 7.5, 'y' => 6.0],
            ],
            [
                'type' => 'answers',
                'from' => 1,
                'to' => 100,
                'options' => ['A', 'B', 'C', 'D', 'E'],
                'bubbleRadius' => 2.0,
                'bubbleGap' => ['x' => 5.8, 'y' => 6.8],
                'blocks' => [
                    ['from' => 1, 'to' => 25, 'origin' => ['x' => 22, 'y' => 105]],
                    ['from' => 26, 'to' => 50, 'origin' => ['x' => 68, 'y' => 105]],
                    ['from' => 51, 'to' => 75, 'origin' => ['x' => 114, 'y' => 105]],
                    ['from' => 76, 'to' => 100, 'origin' => ['x' => 160, 'y' => 105]],
                ],
            ],
        ],
        'thresholds' => [
            'marked' => 0.42,
            'blank' => 0.18,
            'doubleDiff' => 0.12,
        ],
    ];

    $medoo->insert('form_templates', [
        'school_id' => null,
        'code' => 'std-100q-v1',
        'name' => 'Standart 100 Soru Formu (A4)',
        'definition_json' => json_encode($templateDef, JSON_UNESCAPED_UNICODE),
        'is_system' => 1,
    ]);
}

// 9. Official LGS (90Q), TYT (120Q), and AYT (160Q) System Optical Form Templates
require __DIR__ . '/seed_exam_templates.php';

echo "Seed islemi basariyla tamamlandi!\n";
echo "Demo kullanicilari (Tum parolalar: Demo1234!):\n";
echo "  - Super Admin : superadmin@optikanaliz.test\n";
echo "  - Okul Muduru : mudur@ornekokul.test (Ornek Anadolu Lisesi)\n";
echo "  - Ogretmen    : ogretmen@ornekokul.test (Ornek Anadolu Lisesi)\n";
echo "  - Ogrenci     : ogrenci@ornekokul.test (Deniz Kaya)\n";
echo "  - Veli        : veli@ornekokul.test (Selin Kaya)\n";
echo "  - 2. Okul     : mudur@denemefen.test (Deneme Fen Lisesi)\n";
