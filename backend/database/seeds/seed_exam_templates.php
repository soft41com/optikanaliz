<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$config = require dirname(__DIR__, 2) . '/config/app.php';
$dbFactory = require dirname(__DIR__, 2) . '/config/database.php';
$medoo = $dbFactory($config['db']);

$anchors = [
    ['id' => 'TL', 'x' => 10, 'y' => 10, 'size' => 8],
    ['id' => 'TR', 'x' => 200, 'y' => 10, 'size' => 8],
    ['id' => 'BL', 'x' => 10, 'y' => 287, 'size' => 8],
    ['id' => 'BR', 'x' => 200, 'y' => 287, 'size' => 8],
];

$commonStudentField = [
    'type' => 'student_no',
    'label' => 'Ogrenci Numarasi',
    'digits' => 8,
    'origin' => ['x' => 20, 'y' => 36],
    'bubbleRadius' => 2.0,
    'bubbleGap' => ['x' => 6.2, 'y' => 5.4],
];

$commonBookletField = [
    'type' => 'booklet',
    'label' => 'Kitapcik Turu',
    'options' => ['A', 'B', 'C', 'D'],
    'origin' => ['x' => 84, 'y' => 42],
    'bubbleRadius' => 2.2,
    'bubbleGap' => ['x' => 7.5, 'y' => 6.0],
];

$templates = [
    // 1. LGS - 90 Soru (4 Şıklı: A, B, C, D) - Her ders 1'den başlar!
    [
        'code' => 'lgs-90q-v1',
        'name' => 'LGS Standart Optik Formu (90 Soru · 4 Şıklı)',
        'definition' => [
            'id' => 'lgs-90q-v1',
            'examType' => 'LGS',
            'name' => 'LGS Standart Optik Formu (90 Soru)',
            'description' => 'MEB LGS uyumlu (her ders 1\'den başlar): Türkçe (1–20), İnkılap (1–10), Din Kültürü (1–10), Yabancı Dil (1–10), Matematik (1–20), Fen Bilimleri (1–20).',
            'questionCount' => 90,
            'wrongPenaltyRatio' => 0.3333,
            'page' => ['width' => 210, 'height' => 297, 'unit' => 'mm'],
            'anchors' => $anchors,
            'fields' => [
                $commonStudentField,
                $commonBookletField,
                [
                    'type' => 'answers',
                    'from' => 1,
                    'to' => 90,
                    'options' => ['A', 'B', 'C', 'D'],
                    'bubbleRadius' => 1.85,
                    'bubbleGap' => ['x' => 6.2, 'y' => 5.3],
                    'blocks' => [
                        ['title' => 'TÜRKÇE', 'subjectCode' => 'TRK', 'from' => 1, 'to' => 20, 'displayFrom' => 1, 'origin' => ['x' => 24, 'y' => 106]],
                        ['title' => 'İNKILAP TARİHİ', 'subjectCode' => 'INK', 'from' => 21, 'to' => 30, 'displayFrom' => 1, 'origin' => ['x' => 24, 'y' => 225]],
                        ['title' => 'DİN KÜLTÜRÜ', 'subjectCode' => 'DIN', 'from' => 31, 'to' => 40, 'displayFrom' => 1, 'origin' => ['x' => 70, 'y' => 106]],
                        ['title' => 'YABANCI DİL', 'subjectCode' => 'ING', 'from' => 41, 'to' => 50, 'displayFrom' => 1, 'origin' => ['x' => 70, 'y' => 176]],
                        ['title' => 'MATEMATİK', 'subjectCode' => 'MAT', 'from' => 51, 'to' => 70, 'displayFrom' => 1, 'origin' => ['x' => 116, 'y' => 106]],
                        ['title' => 'FEN BİLİMLERİ', 'subjectCode' => 'FEN', 'from' => 71, 'to' => 90, 'displayFrom' => 1, 'origin' => ['x' => 162, 'y' => 106]],
                    ],
                ],
            ],
            'thresholds' => ['marked' => 0.42, 'blank' => 0.18, 'doubleDiff' => 0.12],
        ],
    ],

    // 2. TYT - 120 Soru (5 Şıklı: A, B, C, D, E) - Her ders 1'den başlar!
    [
        'code' => 'tyt-120q-v1',
        'name' => 'TYT Standart Optik Formu (120 Soru · 5 Şıklı)',
        'definition' => [
            'id' => 'tyt-120q-v1',
            'examType' => 'TYT',
            'name' => 'TYT Standart Optik Formu (120 Soru)',
            'description' => 'ÖSYM TYT uyumlu (her test 1\'den başlar): Türkçe (1–40), Sosyal Bilimler (1–20), Temel Matematik (1–40), Fen Bilimleri (1–20).',
            'questionCount' => 120,
            'wrongPenaltyRatio' => 0.25,
            'page' => ['width' => 210, 'height' => 297, 'unit' => 'mm'],
            'anchors' => $anchors,
            'fields' => [
                $commonStudentField,
                $commonBookletField,
                [
                    'type' => 'answers',
                    'from' => 1,
                    'to' => 120,
                    'options' => ['A', 'B', 'C', 'D', 'E'],
                    'bubbleRadius' => 1.65,
                    'bubbleGap' => ['x' => 5.4, 'y' => 4.35],
                    'blocks' => [
                        ['title' => 'TÜRKÇE', 'subjectCode' => 'TRK', 'from' => 1, 'to' => 40, 'displayFrom' => 1, 'origin' => ['x' => 23, 'y' => 105]],
                        ['title' => 'SOSYAL BİLİMLER', 'subjectCode' => 'SOS', 'from' => 41, 'to' => 60, 'displayFrom' => 1, 'origin' => ['x' => 69, 'y' => 105]],
                        ['title' => 'TEMEL MATEMATİK', 'subjectCode' => 'MAT', 'from' => 61, 'to' => 100, 'displayFrom' => 1, 'origin' => ['x' => 115, 'y' => 105]],
                        ['title' => 'FEN BİLİMLERİ', 'subjectCode' => 'FEN', 'from' => 101, 'to' => 120, 'displayFrom' => 1, 'origin' => ['x' => 161, 'y' => 105]],
                    ],
                ],
            ],
            'thresholds' => ['marked' => 0.42, 'blank' => 0.18, 'doubleDiff' => 0.12],
        ],
    ],

    // 3. AYT - 160 Soru (5 Şıklı: A, B, C, D, E) - Her test 1'den başlar!
    [
        'code' => 'ayt-160q-v1',
        'name' => 'AYT Standart Optik Formu (160 Soru · 5 Şıklı)',
        'definition' => [
            'id' => 'ayt-160q-v1',
            'examType' => 'AYT',
            'name' => 'AYT Standart Optik Formu (160 Soru)',
            'description' => 'ÖSYM AYT uyumlu (her test 1\'den başlar): Edebiyat–Sosyal 1 (1–40), Sosyal Bilimler 2 (1–40), Matematik (1–40), Fen Bilimleri (1–40).',
            'questionCount' => 160,
            'wrongPenaltyRatio' => 0.25,
            'page' => ['width' => 210, 'height' => 297, 'unit' => 'mm'],
            'anchors' => $anchors,
            'fields' => [
                $commonStudentField,
                $commonBookletField,
                [
                    'type' => 'answers',
                    'from' => 1,
                    'to' => 160,
                    'options' => ['A', 'B', 'C', 'D', 'E'],
                    'bubbleRadius' => 1.65,
                    'bubbleGap' => ['x' => 5.4, 'y' => 4.35],
                    'blocks' => [
                        ['title' => 'EDEBİYAT – SOSYAL 1', 'subjectCode' => 'TRK', 'from' => 1, 'to' => 40, 'displayFrom' => 1, 'origin' => ['x' => 23, 'y' => 105]],
                        ['title' => 'SOSYAL BİLİMLER 2', 'subjectCode' => 'SOS', 'from' => 41, 'to' => 80, 'displayFrom' => 1, 'origin' => ['x' => 69, 'y' => 105]],
                        ['title' => 'MATEMATİK', 'subjectCode' => 'MAT', 'from' => 81, 'to' => 120, 'displayFrom' => 1, 'origin' => ['x' => 115, 'y' => 105]],
                        ['title' => 'FEN BİLİMLERİ', 'subjectCode' => 'FEN', 'from' => 121, 'to' => 160, 'displayFrom' => 1, 'origin' => ['x' => 161, 'y' => 105]],
                    ],
                ],
            ],
            'thresholds' => ['marked' => 0.42, 'blank' => 0.18, 'doubleDiff' => 0.12],
        ],
    ],

    // 4. KPSS - 120 Soru (5 Şıklı: A, B, C, D, E) - Genel Yetenek (60) + Genel Kültür (60), her ders 1'den başlar!
    [
        'code' => 'kpss-120q-v1',
        'name' => 'KPSS Standart Optik Formu (120 Soru · 5 Şıklı)',
        'definition' => [
            'id' => 'kpss-120q-v1',
            'examType' => 'KPSS',
            'name' => 'KPSS Standart Optik Formu (120 Soru)',
            'description' => 'ÖSYM KPSS Genel Yetenek – Genel Kültür uyumlu (her ders 1\'den başlar): Türkçe (1–30), Matematik (1–30), Tarih (1–27), Coğrafya (1–18), Vatandaşlık (1–9), Güncel Bilgiler (1–6).',
            'questionCount' => 120,
            'wrongPenaltyRatio' => 0.25,
            'page' => ['width' => 210, 'height' => 297, 'unit' => 'mm'],
            'anchors' => $anchors,
            'fields' => [
                $commonStudentField,
                $commonBookletField,
                [
                    'type' => 'answers',
                    'from' => 1,
                    'to' => 120,
                    'options' => ['A', 'B', 'C', 'D', 'E'],
                    'bubbleRadius' => 1.65,
                    'bubbleGap' => ['x' => 5.4, 'y' => 4.35],
                    'blocks' => [
                        ['title' => 'TÜRKÇE (GY)', 'subjectCode' => 'TRK', 'from' => 1, 'to' => 30, 'displayFrom' => 1, 'origin' => ['x' => 23, 'y' => 105]],
                        ['title' => 'MATEMATİK (GY)', 'subjectCode' => 'MAT', 'from' => 31, 'to' => 60, 'displayFrom' => 1, 'origin' => ['x' => 69, 'y' => 105]],
                        ['title' => 'TARİH (GK)', 'subjectCode' => 'TAR', 'from' => 61, 'to' => 87, 'displayFrom' => 1, 'origin' => ['x' => 115, 'y' => 105]],
                        ['title' => 'COĞRAFYA (GK)', 'subjectCode' => 'COG', 'from' => 88, 'to' => 105, 'displayFrom' => 1, 'origin' => ['x' => 161, 'y' => 105]],
                        ['title' => 'VATANDAŞLIK', 'subjectCode' => 'VAT', 'from' => 106, 'to' => 114, 'displayFrom' => 1, 'origin' => ['x' => 161, 'y' => 197]],
                        ['title' => 'GÜNCEL BİLGİLER', 'subjectCode' => 'GUN', 'from' => 115, 'to' => 120, 'displayFrom' => 1, 'origin' => ['x' => 161, 'y' => 250]],
                    ],
                ],
            ],
            'thresholds' => ['marked' => 0.42, 'blank' => 0.18, 'doubleDiff' => 0.12],
        ],
    ],

    // 5. Standart 100 Soru Formu (A4 · 4 Şıklı: A, B, C, D)
    [
        'code' => 'std-100q-4opt-v1',
        'name' => 'Standart 100 Soru Formu (A4 · 4 Şıklı)',
        'definition' => [
            'id' => 'std-100q-4opt-v1',
            'examType' => 'GENEL',
            'name' => 'Standart 100 Soru Formu (A4 · 4 Şıklı)',
            'description' => 'Ortaokul ve 4 şıklı genel denemeler için A4 standart 100 soruluk (4×25 blok) optik cevap formu.',
            'questionCount' => 100,
            'wrongPenaltyRatio' => 0.3333,
            'page' => ['width' => 210, 'height' => 297, 'unit' => 'mm'],
            'anchors' => $anchors,
            'fields' => [
                $commonStudentField,
                $commonBookletField,
                [
                    'type' => 'answers',
                    'from' => 1,
                    'to' => 100,
                    'options' => ['A', 'B', 'C', 'D'],
                    'bubbleRadius' => 2.0,
                    'bubbleGap' => ['x' => 6.4, 'y' => 6.8],
                    'blocks' => [
                        ['title' => 'SORULAR 1–25', 'from' => 1, 'to' => 25, 'origin' => ['x' => 28, 'y' => 105]],
                        ['title' => 'SORULAR 26–50', 'from' => 26, 'to' => 50, 'origin' => ['x' => 74, 'y' => 105]],
                        ['title' => 'SORULAR 51–75', 'from' => 51, 'to' => 75, 'origin' => ['x' => 120, 'y' => 105]],
                        ['title' => 'SORULAR 76–100', 'from' => 76, 'to' => 100, 'origin' => ['x' => 166, 'y' => 105]],
                    ],
                ],
            ],
            'thresholds' => ['marked' => 0.42, 'blank' => 0.18, 'doubleDiff' => 0.12],
        ],
    ],
];

foreach ($templates as $tpl) {
    $json = json_encode($tpl['definition'], JSON_UNESCAPED_UNICODE);
    $existing = $medoo->get('form_templates', 'id', ['code' => $tpl['code']]);
    if ($existing) {
        $medoo->update('form_templates', [
            'name' => $tpl['name'],
            'definition_json' => $json,
            'is_system' => 1,
        ], ['id' => (int) $existing]);
        echo "[UPDATE] {$tpl['code']} - {$tpl['name']}\n";
    } else {
        $medoo->insert('form_templates', [
            'school_id' => null,
            'code' => $tpl['code'],
            'name' => $tpl['name'],
            'definition_json' => $json,
            'is_system' => 1,
        ]);
        echo "[INSERT] {$tpl['code']} - {$tpl['name']}\n";
    }
}

echo "LGS, TYT, AYT, KPSS ve Standart 100 Soru (4 Sikli) optik form sablonlari guncellendi!\n";
