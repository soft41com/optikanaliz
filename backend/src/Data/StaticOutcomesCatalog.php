<?php

declare(strict_types=1);

namespace App\Data;

use PDO;

/**
 * Authoritative, static (read-only) Turkish curriculum outcomes catalog organized by:
 *   Exam Type (LGS, TYT, AYT, KPSS) -> Subject Name -> Unit Name -> Outcomes
 *
 * Compiled from current MEB Talim ve Terbiye Kurulu Başkanlığı (TTKB) 8. sınıf LGS öğretim programları
 * and ÖSYM YKS (TYT / AYT) & KPSS Genel Yetenek - Genel Kültür güncel sınav kapsamları.
 */
final class StaticOutcomesCatalog
{
    public const EXAM_TYPES = [
        'LGS' => [
            'code' => 'LGS',
            'label' => 'LGS',
            'full_name' => 'Liselere Geçiş Sistemi (8. Sınıf MEB)',
            'description' => 'MEB 8. sınıf öğretim programlarına göre güncel LGS kazanımları',
        ],
        'TYT' => [
            'code' => 'TYT',
            'label' => 'TYT',
            'full_name' => 'Temel Yeterlilik Testi (YKS 1. Oturum)',
            'description' => 'ÖSYM YKS 1. oturum (9. ve 10. sınıf ağırlıklı) güncel TYT kazanımları',
        ],
        'AYT' => [
            'code' => 'AYT',
            'label' => 'AYT',
            'full_name' => 'Alan Yeterlilik Testleri (YKS 2. Oturum)',
            'description' => 'ÖSYM YKS 2. oturum (Sayısal, Eşit Ağırlık, Sözel) güncel AYT kazanımları',
        ],
        'KPSS' => [
            'code' => 'KPSS',
            'label' => 'KPSS',
            'full_name' => 'KPSS Genel Yetenek – Genel Kültür',
            'description' => 'ÖSYM KPSS Lisans / Ön Lisans / Ortaöğretim güncel konu ve kazanımları',
        ],
    ];

    /**
     * Returns the full structured catalog:
     * [exam_type => [subject_name => [ [code, grade, unit, title], ... ]]]
     *
     * @return array<string, array<string, list<array{0: string, 1: int, 2: string, 3: string}>>>
     */
    public static function catalog(): array
    {
        return [
            'LGS' => self::lgs(),
            'TYT' => self::tyt(),
            'AYT' => self::ayt(),
            'KPSS' => self::kpss(),
        ];
    }

    /**
     * Flattens the catalog into database-ready rows with deterministic sort_order.
     *
     * @return list<array<string, mixed>>
     */
    public static function allRows(): array
    {
        $rows = [];
        $order = 1;
        foreach (self::catalog() as $examType => $subjects) {
            foreach ($subjects as $subjectName => $items) {
                foreach ($items as [$code, $grade, $unitName, $title]) {
                    $rows[] = [
                        'exam_type' => $examType,
                        'subject_name' => $subjectName,
                        'unit_name' => $unitName,
                        'grade' => $grade,
                        'code' => $code,
                        'title' => $title,
                        'sort_order' => $order++,
                    ];
                }
            }
        }
        return $rows;
    }

    /**
     * Idempotently syncs the static catalog into the `outcomes` table, remaps any legacy demo
     * outcome references in `exam_questions`, and cleans up non-system rows.
     */
    public static function syncToDatabase(PDO $pdo): int
    {
        $rows = self::allRows();

        $pdo->beginTransaction();
        try {
            $upsert = $pdo->prepare('
                INSERT INTO outcomes (exam_type, school_id, subject_id, subject_name, unit_name, grade, code, title, sort_order, is_system)
                VALUES (:exam_type, NULL, NULL, :subject_name, :unit_name, :grade, :code, :title, :sort_order, 1)
                ON DUPLICATE KEY UPDATE
                    exam_type = VALUES(exam_type),
                    school_id = NULL,
                    subject_id = NULL,
                    subject_name = VALUES(subject_name),
                    unit_name = VALUES(unit_name),
                    grade = VALUES(grade),
                    title = VALUES(title),
                    sort_order = VALUES(sort_order),
                    is_system = 1
            ');

            $validCodes = [];
            foreach ($rows as $row) {
                $upsert->execute([
                    ':exam_type' => $row['exam_type'],
                    ':subject_name' => $row['subject_name'],
                    ':unit_name' => $row['unit_name'],
                    ':grade' => $row['grade'],
                    ':code' => $row['code'],
                    ':title' => $row['title'],
                    ':sort_order' => $row['sort_order'],
                ]);
                $validCodes[] = $row['code'];
            }

            // Remap legacy demo codes in exam_questions to official static catalog IDs before cleanup
            $legacyMap = [
                'M.12.1.1' => 'AYT.MAT.07',
                'M.12.2.1' => 'AYT.MAT.08',
                'T.12.1.1' => 'TYT.TR.03',
                'F.12.1.1' => 'AYT.FIZ.11',
            ];
            foreach ($legacyMap as $oldCode => $newCode) {
                $oldStmt = $pdo->prepare('SELECT id FROM outcomes WHERE code = :c LIMIT 1');
                $oldStmt->execute([':c' => $oldCode]);
                $oldId = $oldStmt->fetchColumn();

                $newStmt = $pdo->prepare('SELECT id FROM outcomes WHERE code = :c LIMIT 1');
                $newStmt->execute([':c' => $newCode]);
                $newId = $newStmt->fetchColumn();

                if ($oldId && $newId && (int) $oldId !== (int) $newId) {
                    $updQ = $pdo->prepare('UPDATE exam_questions SET outcome_id = :new_id WHERE outcome_id = :old_id');
                    $updQ->execute([':new_id' => (int) $newId, ':old_id' => (int) $oldId]);
                }
            }

            // Remove any non-catalog (old school-custom) outcome records so only fixed official data remains
            $placeholders = implode(',', array_fill(0, count($validCodes), '?'));
            $del = $pdo->prepare("DELETE FROM outcomes WHERE code NOT IN ({$placeholders})");
            $del->execute($validCodes);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return count($rows);
    }

    private static function lgs(): array
    {
        return [
            'Türkçe' => [
                ['LGS.TR.01', 8, 'Sözcükte Anlam', 'Bağlamdan yararlanarak bilmediği kelime ve kelime gruplarının gerçek, mecaz ve terim anlamlarını tahmin eder.'],
                ['LGS.TR.02', 8, 'Sözcükte Anlam', 'Deyim, atasözü ve özdeyişlerin metne katkısını belirler.'],
                ['LGS.TR.03', 8, 'Cümlede Anlam', 'Cümleler arasındaki neden-sonuç, amaç-sonuç, koşul, karşılaştırma ve benzetme ilişkilerini belirler.'],
                ['LGS.TR.04', 8, 'Cümlede Anlam', 'Öznel ve nesnel yargıları, örtülü anlamı ve cümledeki duygu/düşünceyi ayırt eder.'],
                ['LGS.TR.05', 8, 'Paragrafta Anlam', 'Metnin konusunu, ana fikrini / ana duygusunu ve yardımcı fikirlerini belirler.'],
                ['LGS.TR.06', 8, 'Paragrafta Anlam', 'Metnin yapısını (giriş-gelişme-sonuç, düşünce akışını bozan cümle, paragraf oluşturma) analiz eder.'],
                ['LGS.TR.07', 8, 'Paragrafta Anlam', 'Metindeki anlatım biçimlerini (açıklama, tartışma, betimleme, öyküleme) ve düşünceyi geliştirme yollarını belirler.'],
                ['LGS.TR.08', 8, 'Metin Türleri ve Söz Sanatları', 'Metin türlerini (hikâye, roman, makale, deneme, fıkra, biyografi, anı, gezi yazısı) ayırt eder.'],
                ['LGS.TR.09', 8, 'Metin Türleri ve Söz Sanatları', 'Metindeki söz sanatlarını (benzetme, kişileştirme, konuşturma, abartma, tezat) tespit eder.'],
                ['LGS.TR.10', 8, 'Görsel Okuma ve Sözel Mantık', 'Grafik, tablo, çizelge ve infografiklerle sunulan bilgileri yorumlar; sözel mantık ve muhakeme problemlerini çözer.'],
                ['LGS.TR.11', 8, 'Fiilimsiler', 'Fiilimsilerin (isim-fiil, sıfat-fiil, zarf-fiil) cümledeki işlevlerini kavrar ve ayırt eder.'],
                ['LGS.TR.12', 8, 'Cümlenin Ögeleri', 'Cümlenin temel (özne, yüklem) ve yardımcı ögelerini (nesne, yer tamlayıcısı, zarf tamlayıcısı) ayırt eder.'],
                ['LGS.TR.13', 8, 'Fiilde Çatı', 'Fiillerin öznesine (etken, edilgen) ve nesnesine (geçişli, geçişsiz) göre çatı özelliklerini kavrar.'],
                ['LGS.TR.14', 8, 'Cümle Türleri', 'Cümleleri yüklemin türüne, yüklemin yerine, anlamına ve yapısına göre sınıflandırır.'],
                ['LGS.TR.15', 8, 'Anlatım Bozuklukları', 'Cümledeki dil bilgisine ve anlama dayalı anlatım bozukluklarını belirler ve düzeltir.'],
                ['LGS.TR.16', 8, 'Yazım ve Noktalama', 'Yazım kurallarını (büyük harfler, birleşik/ayrı yazım, sayıların ve kısaltmaların yazımı) doğru uygular.'],
                ['LGS.TR.17', 8, 'Yazım ve Noktalama', 'Noktalama işaretlerini (nokta, virgül, noktalı virgül, iki nokta, tırnak, kesme vb.) işlevine uygun kullanır.'],
            ],
            'Matematik' => [
                ['LGS.MAT.01', 8, 'Çarpanlar ve Katlar', 'Verilen pozitif tam sayıların pozitif tam sayı çarpanlarını bulur, asal çarpanlarının çarpımı şeklinde yazar.'],
                ['LGS.MAT.02', 8, 'Çarpanlar ve Katlar', 'İki doğal sayının EBOB ve EKOK değerlerini hesaplar, aralarında asal sayıları belirler ve ilgili problemleri çözer.'],
                ['LGS.MAT.03', 8, 'Üslü İfadeler', 'Tam sayıların tam sayı kuvvetlerini hesaplar; üslü ifadelerle ilgili temel kuralları (çarpma, bölme, üssün üssü) uygular.'],
                ['LGS.MAT.04', 8, 'Üslü İfadeler', 'Sayıların ondalık gösterimlerini 10’un tam sayı kuvvetleriyle çözümler; çok büyük ve çok küçük sayıları bilimsel gösterimle ifade eder.'],
                ['LGS.MAT.05', 8, 'Kareköklü İfadeler', 'Tam kare pozitif tam sayılarla bu sayıların karekökleri arasındaki ilişkiyi belirler; tam kare olmayan sayıların yaklaşık değerini tahmin eder.'],
                ['LGS.MAT.06', 8, 'Kareköklü İfadeler', 'Kareköklü ifadeleri a√b biçiminde yazar; kareköklü ifadelerde çarpma, bölme, toplama ve çıkarma işlemlerini yapar.'],
                ['LGS.MAT.07', 8, 'Kareköklü İfadeler', 'Ondalık ifadelerin kareköklerini belirler; gerçek sayıları tanır, rasyonel ve irrasyonel sayılarla ilişkilendirir.'],
                ['LGS.MAT.08', 8, 'Veri Analizi', 'En fazla üç veri grubuna ait çizgi, sütun ve daire grafiklerini yorumlar ve verileri uygun grafik türlerine dönüştürür.'],
                ['LGS.MAT.09', 8, 'Basit Olayların Olma Olasılığı', 'Bir olaya ait olası durumları belirler; basit bir olayın olma olasılığını hesaplar ve yorumlar.'],
                ['LGS.MAT.10', 8, 'Cebirsel İfadeler ve Özdeşlikler', 'Cebirsel ifadeleri çarpar; tam kare ve iki kare farkı özdeşliklerini modellerle açıklar ve çarpanlara ayırma işlemlerini yapar.'],
                ['LGS.MAT.11', 8, 'Doğrusal Denklemler', 'Birinci dereceden bir bilinmeyenli denklemleri çözer; koordinat sistemini tanır ve sıralı ikilileri gösterir.'],
                ['LGS.MAT.12', 8, 'Doğrusal Denklemler', 'Doğrusal ilişki içeren gerçek hayat durumlarına ait denklem, tablo ve grafik oluşturur; doğrunun eğimini modellerle açıklar.'],
                ['LGS.MAT.13', 8, 'Eşitsizlikler', 'Birinci dereceden bir bilinmeyenli eşitsizlikleri çözer ve çözüm kümesini sayı doğrusunda gösterir.'],
                ['LGS.MAT.14', 8, 'Üçgenler', 'Üçgende kenarortay, açıortay ve yüksekliği inşa eder; üçgen eşitsizliği ile kenar-açı ilişkilerini kurar.'],
                ['LGS.MAT.15', 8, 'Üçgenler', 'Yeterli sayıda elemanının ölçüleri verilen bir üçgeni çizer; Pisagor bağıntısını oluşturur ve ilgili problemleri çözer.'],
                ['LGS.MAT.16', 8, 'Eşlik ve Benzerlik', 'Eşlik ve benzerliği ilişkilendirir; eş ve benzer çokgenlerin kenar ve açı özelliklerini kullanarak problemler çözer.'],
                ['LGS.MAT.17', 8, 'Dönüşüm Geometrisi', 'Nokta, doğru parçası ve diğer şekillerin koordinat düzleminde öteleme ve yansıma sonuçlarını belirler.'],
                ['LGS.MAT.18', 8, 'Geometrik Cisimler', 'Dik prizmaları ve dik dairesel silindiri tanır; temel elemanlarını, açınımlarını, yüzey alanlarını ve hacim bağıntılarını kullanır.'],
                ['LGS.MAT.19', 8, 'Geometrik Cisimler', 'Dik piramit ve dik koniyi tanır; temel elemanlarını belirler, inşa eder ve açınımlarını çizer.'],
            ],
            'Fen Bilimleri' => [
                ['LGS.FEN.01', 8, 'Mevsimler ve İklim', 'Mevsimlerin oluşumuna yönelik Dünya’nın dönme ekseninin eğikliğini ve Güneş etrafındaki dolanma hareketini analiz eder.'],
                ['LGS.FEN.02', 8, 'Mevsimler ve İklim', 'İklim ve hava olayları arasındaki farkı açıklar; iklim biliminin çalışma alanlarını ve küresel iklim değişikliğini yorumlar.'],
                ['LGS.FEN.03', 8, 'DNA ve Genetik Kod', 'Nükleotid, gen, DNA ve kromozom kavramlarını ilişkilendirir; DNA’nın yapısını ve kendini eşlemesini model üzerinde açıklar.'],
                ['LGS.FEN.04', 8, 'DNA ve Genetik Kod', 'Kalıtım kavramlarını (baskın, çekinik, genotip, fenotip) kullanarak tek karakter çaprazlamaları yapar ve akraba evliliğinin sakıncalarını tartışır.'],
                ['LGS.FEN.05', 8, 'DNA ve Genetik Kod', 'Mutasyon, modifikasyon, adaptasyon ve doğal seçilim kavramlarını örneklerle karşılaştırır; biyoteknolojik uygulamaları değerlendirir.'],
                ['LGS.FEN.06', 8, 'Basınç', 'Katı basıncını etkileyen değişkenleri (kuvvet, yüzey alanı) deneylerle tespit eder ve günlük yaşam örnekleriyle ilişkilendirir.'],
                ['LGS.FEN.07', 8, 'Basınç', 'Sıvı basıncını etkileyen değişkenleri (derinlik, yoğunluk) ve Pascal prensibini açıklar; açık hava basıncının günlük yaşamdaki uygulamalarını yorumlar.'],
                ['LGS.FEN.08', 8, 'Madde ve Endüstri', 'Periyodik sistemde grup ve periyotların nasıl oluşturulduğunu açıklar; elementleri metal, ametal ve yarı metal olarak sınıflandırır.'],
                ['LGS.FEN.09', 8, 'Madde ve Endüstri', 'Fiziksel ve kimyasal değişimler arasındaki farkları ayırt eder; bileşiklerin kimyasal tepkime sonucunda oluştuğunu ve kütlenin korunduğunu kavrar.'],
                ['LGS.FEN.10', 8, 'Madde ve Endüstri', 'Asit ve bazların genel özelliklerini, pH ölçeğini, asit yağmurlarının etkilerini ve maddelerin ısınma-soğuma grafiklerini (öz ısı, hâl değişimi) analiz eder.'],
                ['LGS.FEN.11', 8, 'Basit Makineler', 'Kaldıraçlar, makaralar, palangalar, eğik düzlem, çıkrık, dişli ve kasnakların sağladığı kuvvet/yol kazancını ve günlük yaşam uygulamalarını açıklar.'],
                ['LGS.FEN.12', 8, 'Enerji Dönüşümleri ve Çevre Bilimi', 'Besin zinciri, besin ağı ve ekoloji piramidinde üretici, tüketici ve ayrıştırıcıların rolünü ve enerji aktarımını açıklar.'],
                ['LGS.FEN.13', 8, 'Enerji Dönüşümleri ve Çevre Bilimi', 'Fotosentez ve hücresel solunum (oksijenli, oksijensiz, fermantasyon) olaylarını ve fotosentez hızını etkileyen faktörleri analiz eder.'],
                ['LGS.FEN.14', 8, 'Enerji Dönüşümleri ve Çevre Bilimi', 'Madde döngülerini (su, oksijen, karbon, azot), sürdürülebilir kalkınmayı ve kaynakların tasarruflu kullanımını değerlendirir.'],
                ['LGS.FEN.15', 8, 'Elektrik Yükleri ve Elektrik Enerjisi', 'Elektriklenmeyi, elektrik yüklerinin etkileşimini, elektroskopun çalışma prensibini ve topraklamanın önemini açıklar.'],
                ['LGS.FEN.16', 8, 'Elektrik Yükleri ve Elektrik Enerjisi', 'Elektrik enerjisinin ısı, ışık ve hareket enerjisine dönüşümünü ve güç santrallerinde elektrik enerjisi üretimini değerlendirir.'],
            ],
            'T.C. İnkılap Tarihi ve Atatürkçülük' => [
                ['LGS.INK.01', 8, 'Bir Kahraman Doğuyor', 'Avrupa’daki gelişmelerin yansımaları bağlamında Osmanlı Devleti’nin 20. yüzyıl başlarındaki siyasi ve sosyal durumunu kavrar.'],
                ['LGS.INK.02', 8, 'Bir Kahraman Doğuyor', 'Mustafa Kemal’in çocukluk ve öğrenim hayatından hareketle fikir hayatını etkileyen olayları, kişileri ve askerlik hayatını analiz eder.'],
                ['LGS.INK.03', 8, 'Millî Uyanış', 'I. Dünya Savaşı’nın sebeplerini, Osmanlı Devleti’nin savaştığı cepheleri ve Mondros Ateşkes Antlaşması sonrası işgalleri değerlendirir.'],
                ['LGS.INK.04', 8, 'Millî Uyanış', 'Kuvayımilliye’nin oluşum sürecini, yararlı ve zararlı cemiyetlerin faaliyetlerini karşılaştırır.'],
                ['LGS.INK.05', 8, 'Millî Uyanış', 'Millî Mücadele’nin hazırlık dönemini (Havza ve Amasya Genelgeleri, Erzurum ve Sivas Kongreleri, Misakımillî ve BMM’nin açılışı) analiz eder.'],
                ['LGS.INK.06', 8, 'Millî Uyanış', 'BMM’ye karşı çıkan ayaklanmaları, alınan tedbirleri ve Sevr Antlaşması’na karşı Türk milletinin tepkisini değerlendirir.'],
                ['LGS.INK.07', 8, 'Ya İstiklal Ya Ölüm', 'Millî Mücadele döneminde Doğu ve Güney cephelerindeki gelişmeleri ve imzalanan antlaşmaları açıklar.'],
                ['LGS.INK.08', 8, 'Ya İstiklal Ya Ölüm', 'Batı cephesindeki muharebeleri (I-II. İnönü, Kütahya-Eskişehir, Sakarya, Büyük Taarruz), Maarif Kongresi’ni ve Tekâlif-i Millîye Emirlerini değerlendirir.'],
                ['LGS.INK.09', 8, 'Ya İstiklal Ya Ölüm', 'Mudanya Ateşkes Antlaşması ve Lozan Barış Antlaşması’nın Türkiye Cumhuriyeti’nin bağımsızlığındaki yerini analiz eder.'],
                ['LGS.INK.10', 8, 'Atatürkçülük ve Çağdaşlaşan Türkiye', 'Atatürk ilkelerinin (Cumhuriyetçilik, Milliyetçilik, Halkçılık, Devletçilik, Laiklik, İnkılapçılık) amaç ve niteliklerini açıklar.'],
                ['LGS.INK.11', 8, 'Atatürkçülük ve Çağdaşlaşan Türkiye', 'Siyasi, hukuki, eğitim-kültür, toplumsal ve ekonomik alanda yapılan inkılapların çağdaşlaşma sürecine etkisini değerlendirir.'],
                ['LGS.INK.12', 8, 'Demokratikleşme Çabaları', 'Çok partili siyasi hayata geçiş denemelerini ve Cumhuriyet yönetimine yönelik tehditleri (Şeyh Sait, İzmir Suikastı, Menemen) analiz eder.'],
                ['LGS.INK.13', 8, 'Atatürk Dönemi Türk Dış Politikası', 'Atatürk dönemi Türk dış politikasının temel ilkelerini, Montrö Boğazlar Sözleşmesi’ni, Balkan Antantı’nı, Sadabat Paktı’nı ve Hatay’ın anavatana katılmasını açıklar.'],
                ['LGS.INK.14', 8, 'Atatürk’ün Ölümü ve Sonrası', 'Atatürk’ün vefatının yurt içi ve dışındaki yankılarını, eserlerini ve II. Dünya Savaşı sürecinde Türkiye’nin denge politikasını değerlendirir.'],
            ],
            'Din Kültürü ve Ahlak Bilgisi' => [
                ['LGS.DIN.01', 8, 'Kader İnancı', 'Kader ve kaza inancını ayet ve hadislerle açıklar; evrendeki fiziksel, biyolojik ve toplumsal yasaları (sünnetullah) ayırt eder.'],
                ['LGS.DIN.02', 8, 'Kader İnancı', 'İnsanın ilmi, iradesi, sorumluluğu, emek, rızık, tevekkül, ömür ve ecel kavramları ile kader arasındaki ilişkiyi analiz eder.'],
                ['LGS.DIN.03', 8, 'Kader İnancı', 'Hz. Musa’nın (a.s.) hayatını ve Ayetel Kürsi’nin anlamını kavrar.'],
                ['LGS.DIN.04', 8, 'Zekât ve Sadaka', 'İslam’ın paylaşma ve yardımlaşmaya verdiği önemi, zekât ve sadaka ibadetlerinin bireysel ve toplumsal faydalarını açıklar.'],
                ['LGS.DIN.05', 8, 'Zekât ve Sadaka', 'Zekâtın kimlere, hangi mallardan ve ne oranda verileceğini, fitre ve sadaka-i cariye kavramlarını ile Maun Suresi’nin mesajını yorumlar.'],
                ['LGS.DIN.06', 8, 'Din ve Hayat', 'Din, birey ve toplum arasındaki ilişkiyi ve İslam dininin can, nesil, akıl, mal ve din emniyeti ilkelerini analiz eder.'],
                ['LGS.DIN.07', 8, 'Din ve Hayat', 'Hz. Yusuf’un (a.s.) hayatından çıkarılacak ahlaki ilkeleri ve Asr Suresi’nin anlamını kavrar.'],
                ['LGS.DIN.08', 8, 'Hz. Muhammed’in Örnekliği', 'Hz. Muhammed’in (s.a.v.) doğruluğunu, güvenilirliğini (Muhammedü’l-Emin), merhametini, istişareye ve hak gözetmeye verdiği önemi örneklerle açıklar.'],
                ['LGS.DIN.09', 8, 'Hz. Muhammed’in Örnekliği', 'Kureyş Suresi’nin anlamını ve mesajlarını yorumlar.'],
                ['LGS.DIN.10', 8, 'Kur’an-ı Kerim ve Özellikleri', 'İslam dininin temel kaynaklarını, Kur’an-ı Kerim’in ana konularını (inanç, ibadet, ahlak, sosyal hayat, kıssalar) ve temel özelliklerini açıklar.'],
            ],
            'İngilizce' => [
                ['LGS.ING.01', 8, 'Unit 1: Friendship', 'Accepting and refusing invitations, apologizing, giving explanations/reasons, and describing personal traits.'],
                ['LGS.ING.02', 8, 'Unit 2: Teen Life', 'Expressing likes, dislikes, preferences, daily routines, free-time activities, and stating personal opinions.'],
                ['LGS.ING.03', 8, 'Unit 3: In the Kitchen', 'Describing simple cooking processes using sequence words, kitchen tools, ingredients, and expressing preferences.'],
                ['LGS.ING.04', 8, 'Unit 4: On the Phone', 'Following phone conversations, stating decisions taken at the time of speaking, and leaving/taking messages.'],
                ['LGS.ING.05', 8, 'Unit 5: The Internet', 'Understanding Internet habits, online safety rules, digital communication types, and accepting/refusing requests.'],
                ['LGS.ING.06', 8, 'Unit 6: Adventures', 'Expressing preferences and making comparisons about extreme sports and adventurous activities.'],
                ['LGS.ING.07', 8, 'Unit 7: Tourism', 'Describing places, holiday types, cultural/historic sites, accommodation preferences, and talking about experiences.'],
                ['LGS.ING.08', 8, 'Unit 8: Chores', 'Expressing obligations, household responsibilities, school/library rules, and likes/dislikes about chores.'],
                ['LGS.ING.09', 8, 'Unit 9: Science', 'Describing actions happening currently and in the past regarding scientific achievements, inventions, and discoveries.'],
                ['LGS.ING.10', 8, 'Unit 10: Natural Forces', 'Making predictions about the future, giving reasons/results of natural disasters, and discussing precautions.'],
            ],
        ];
    }

    private static function tyt(): array
    {
        return [
            'Türkçe' => [
                ['TYT.TR.01', 10, 'Sözcükte Anlam', 'Sözcüklerin gerçek, mecaz, yan ve terim anlamlarını; deyim, atasözü, ikileme ve söz öbeklerinin bağlamsal anlamını çözümler.'],
                ['TYT.TR.02', 10, 'Cümlede Anlam', 'Cümleler arası anlam ilişkilerini, cümle yorumlamayı, yakın/çelişen anlamlı cümleleri ve anlatım özelliklerini belirler.'],
                ['TYT.TR.03', 10, 'Paragrafta Anlam', 'Paragrafın konusunu, ana düşüncesini, yardımcı düşüncelerini ve başlığını ayırt eder.'],
                ['TYT.TR.04', 10, 'Paragrafta Yapı ve Anlatım', 'Paragraf tamamlama, akışı bozan cümle, paragrafı ikiye bölme, yer değiştirme ve anlatım tekniklerini analiz eder.'],
                ['TYT.TR.05', 9, 'Ses Bilgisi', 'Ünlü ve ünsüz ses olaylarını (ünlü düşmesi, daralması, türemesi, ünsüz benzeşmesi, yumuşaması, türemesi, kaynaştırma) tespit eder.'],
                ['TYT.TR.06', 9, 'Yazım Kuralları', 'TDK güncel yazım kılavuzuna göre büyük harfler, de/ki/mi, birleşik kelimeler, kısaltmalar ve sayıların yazımını uygular.'],
                ['TYT.TR.07', 9, 'Noktalama İşaretleri', 'Tüm noktalama işaretlerinin (nokta, virgül, noktalı virgül, iki nokta, üç nokta, kesme, tırnak, yay ayraç vb.) doğru kullanımını belirler.'],
                ['TYT.TR.08', 9, 'Sözcükte Yapı', 'Kök türlerini, yapım ve çekim eklerini; basit, türemiş ve birleşik sözcük yapılarını çözümler.'],
                ['TYT.TR.09', 9, 'Sözcük Türleri', 'İsim, isim tamlamaları, sıfat, zamir, zarf, edat, bağlaç ve ünlemlerin cümledeki görevlerini ayırt eder.'],
                ['TYT.TR.10', 10, 'Fiiller ve Fiilimsiler', 'Fiilde kip, kişi, ek fiil, fiilde yapı ve fiilimsilerin (isim-fiil, sıfat-fiil, zarf-fiil) işlevlerini analiz eder.'],
                ['TYT.TR.11', 10, 'Fiilde Çatı', 'Özne-yüklem ve nesne-yüklem ilişkisine göre fiilde çatı özelliklerini belirler.'],
                ['TYT.TR.12', 10, 'Cümlenin Ögeleri', 'Cümlenin temel ve yardımcı ögelerini, ara söz ve cümle dışı unsurları doğru biçimde ayırır.'],
                ['TYT.TR.13', 10, 'Cümle Türleri', 'Cümleleri yapısına, yükleminin türüne, yükleminin yerine ve anlamına göre sınıflandırır.'],
                ['TYT.TR.14', 10, 'Anlatım Bozuklukları', 'Anlama ve dil bilgisine dayalı anlatım bozukluklarını tespit eder ve giderir.'],
            ],
            'Temel Matematik' => [
                ['TYT.MAT.01', 9, 'Temel Kavramlar ve Sayılar', 'Sayı kümeleri, tek-çift sayılar, ardışık sayılar, faktöriyel ve basamak kavramı ile ilgili işlemleri yapar.'],
                ['TYT.MAT.02', 9, 'Bölme, Bölünebilme ve EBOB-EKOK', 'Bölme algoritması, bölünebilme kuralları, asal çarpanlara ayırma ve EBOB-EKOK problemlerini çözer.'],
                ['TYT.MAT.03', 9, 'Rasyonel Sayılar', 'Rasyonel ve ondalık sayılarda dört işlem, sıralama ve devirli ondalık açılımlarla işlem yapar.'],
                ['TYT.MAT.04', 9, 'Birinci Dereceden Denklemler ve Eşitsizlikler', 'Birinci dereceden bir ve iki bilinmeyenli denklem ve eşitsizlik sistemlerinin çözüm kümesini bulur.'],
                ['TYT.MAT.05', 9, 'Mutlak Değer', 'Mutlak değer içeren denklem ve eşitsizliklerin çözüm kümesini hesaplar.'],
                ['TYT.MAT.06', 9, 'Üslü Sayılar', 'Üslü ifadelerin özelliklerini kullanarak denklem, eşitsizlik ve sıralama problemlerini çözer.'],
                ['TYT.MAT.07', 9, 'Köklü Sayılar', 'Köklü ifadelerde işlemler, paydayı rasyonel yapma ve köklü denklem çözümleri yapar.'],
                ['TYT.MAT.08', 10, 'Çarpanlara Ayırma', 'Özdeşlikler ve çarpanlara ayırma yöntemlerini kullanarak rasyonel cebirsel ifadeleri sadeleştirir.'],
                ['TYT.MAT.09', 9, 'Oran ve Orantı', 'Doğru, ters ve bileşik orantı ile aritmetik-geometrik ortalama problemlerini çözer.'],
                ['TYT.MAT.10', 9, 'Sayı ve Kesir Problemleri', 'Günlük hayat durumlarını matematiksel denkleme dökerek sayı ve kesir problemlerini çözer.'],
                ['TYT.MAT.11', 9, 'Yaş ve İşçi Problemleri', 'Yaş ilişkileri ve birlikte çalışma (işçi-havuz) problemlerini modeller ve çözer.'],
                ['TYT.MAT.12', 9, 'Yüzde, Kâr-Zarar ve Karışım Problemleri', 'Yüzde, indirim-zam, kâr-zarar, faiz ve karışım problemlerini çözer.'],
                ['TYT.MAT.13', 9, 'Hareket ve Grafik Problemleri', 'Hız-zaman-yol ilişkileri ile tablo ve grafik okuma/yorumlama problemlerini çözer.'],
                ['TYT.MAT.14', 9, 'Mantık ve Kümeler', 'Önermeler, bileşik önermeler, niceleyiciler ile kümelerde birleşim, kesişim, fark, tümleme ve kartezyen çarpım işlemlerini yapar.'],
                ['TYT.MAT.15', 10, 'Fonksiyonlar', 'Fonksiyon kavramı, türleri, bileşke, ters fonksiyon ve fonksiyon grafiklerini yorumlar.'],
                ['TYT.MAT.16', 10, 'Polinomlar ve 2. Dereceden Denklemler', 'Polinomlarda işlemler ve kalan bulma ile ikinci dereceden denklemlerin kök-katsayı ilişkilerini kullanır.'],
                ['TYT.MAT.17', 9, 'Veri ve İstatistik', 'Merkezi eğilim (ortalama, medyan, mod) ve merkezi yayılım (açıklık, standart sapma) ölçülerini hesaplar ve yorumlar.'],
                ['TYT.MAT.18', 10, 'Permütasyon, Kombinasyon, Binom ve Olasılık', 'Sayma kuralları, permütasyon, kombinasyon, binom açılımı ve basit olayların olasılığını hesaplar.'],
            ],
            'Geometri' => [
                ['TYT.GEO.01', 9, 'Doğruda ve Üçgende Açılar', 'Paralel doğrular, kesenler ve üçgende iç-dış açı ilişkilerini kullanarak açı hesaplamaları yapar.'],
                ['TYT.GEO.02', 9, 'Dik ve Özel Üçgenler', 'Pisagor, Öklid, 30-60-90, 45-45-90, ikizkenar ve eşkenar üçgen özelliklerini ve temel trigonometrik oranları uygular.'],
                ['TYT.GEO.03', 9, 'Üçgende Yardımcı Elemanlar', 'Açıortay, kenarortay, kenar orta dikme, yükseklik ve üçgende açı-kenar bağıntılarını kullanır.'],
                ['TYT.GEO.04', 9, 'Üçgende Eşlik ve Benzerlik', 'Üçgenlerin eşlik ve benzerlik teoremleri (KKK, KAK, AA, Thales) ile uzunluk ve alan oranlarını hesaplar.'],
                ['TYT.GEO.05', 9, 'Üçgende Alan', 'Üçgenin alan bağıntılarını ve alan paylaşım özelliklerini kullanarak problemler çözer.'],
                ['TYT.GEO.06', 10, 'Çokgenler ve Dörtgenler', 'Düzgün çokgenler ile yamuk, paralelkenar, eşkenar dörtgen, dikdörtgen, kare ve deltoidin açı, uzunluk ve alan özelliklerini uygular.'],
                ['TYT.GEO.07', 10, 'Çember ve Daire', 'Çemberde açı, uzunluk, kiriş, teğet özellikleri ile dairenin çevresi ve alanını hesaplar.'],
                ['TYT.GEO.08', 10, 'Katı Cisimler', 'Dik prizmalar, küp, silindir, piramit, koni ve kürenin yüzey alanı ve hacmini hesaplar.'],
                ['TYT.GEO.09', 10, 'Analitik Geometri Temelleri', 'Koordinat düzleminde iki nokta arası uzaklık, orta nokta, eğim ve doğru denklemi hesaplamalarını yapar.'],
            ],
            'Fizik' => [
                ['TYT.FIZ.01', 9, 'Fizik Bilimine Giriş', 'Fiziğin alt dallarını, temel ve türetilmiş büyüklükleri, skaler ve vektörel nicelikleri ayırt eder.'],
                ['TYT.FIZ.02', 9, 'Madde ve Özellikleri', 'Kütle, hacim, özkütle, dayanıklılık, adezyon, kohezyon, yüzey gerilimi ve kılcallık kavramlarını analiz eder.'],
                ['TYT.FIZ.03', 9, 'Hareket ve Kuvvet', 'Konum, yer değiştirme, sürat, hız, ivme, Newton’un hareket yasaları ve sürtünme kuvvetini problemler üzerinde uygular.'],
                ['TYT.FIZ.04', 9, 'İş, Güç ve Enerji', 'İş, güç, kinetik ve potansiyel enerji, mekanik enerjinin korunumu ve verim kavramlarını hesaplar.'],
                ['TYT.FIZ.05', 9, 'Isı, Sıcaklık ve Genleşme', 'Isı, sıcaklık, iç enerji, termometreler, hâl değişimi, ısıl denge, enerji iletim yolları ve genleşmeyi yorumlar.'],
                ['TYT.FIZ.06', 9, 'Elektrostatik', 'Elektrik yükleri, elektriklenme çeşitleri, elektroskop, iletkenlerde yük dağılımı ve elektriksel kuvveti açıklar.'],
                ['TYT.FIZ.07', 10, 'Elektrik Akımı ve Devreler', 'Ohm yasası, dirençlerin seri/paralel bağlanması, üreteçler, lamba parlaklığı ve elektriksel güç/enerjiyi hesaplar.'],
                ['TYT.FIZ.08', 10, 'Manyetizma', 'Mıknatısların etkileşimini, akım geçen telin manyetik alanını, elektromıknatısı ve Dünya’nın manyetik alanını açıklar.'],
                ['TYT.FIZ.09', 10, 'Basınç ve Kaldırma Kuvveti', 'Katı, durgun sıvı ve gaz basıncı, Bernoulli ilkesi ile sıvıların kaldırma kuvvetini analiz eder.'],
                ['TYT.FIZ.10', 10, 'Dalgalar', 'Dalga hareketinin temel kavramları ile yay, su, ses ve deprem dalgalarının özelliklerini açıklar.'],
                ['TYT.FIZ.11', 10, 'Optik', 'Aydınlanma, gölge, düzlem ve küresel aynalar, kırılma, tam yansıma, mercekler, prizmalar ve renk olaylarını analiz eder.'],
            ],
            'Kimya' => [
                ['TYT.KIM.01', 9, 'Kimya Bilimi', 'Simyadan kimyaya geçişi, kimya disiplinlerini, element-bileşik sembollerini ve laboratuvar güvenlik kurallarını kavrar.'],
                ['TYT.KIM.02', 9, 'Atom ve Periyodik Sistem', 'Atom modellerini, atom altı tanecikleri, izotop-izoton-izobar kavramlarını ve periyodik özelliklerin değişimini analiz eder.'],
                ['TYT.KIM.03', 9, 'Kimyasal Türler Arası Etkileşimler', 'Güçlü etkileşimler (iyonik, kovalent, metalik) ve zayıf etkileşimleri (Van der Waals, hidrojen bağı) ile fiziksel-kimyasal değişimleri ayırt eder.'],
                ['TYT.KIM.04', 9, 'Maddenin Hâlleri', 'Katı, sıvı, gaz ve plazma hâllerinin özelliklerini; buhar basıncı, viskozite, kaynama ve hâl değişim grafiklerini yorumlar.'],
                ['TYT.KIM.05', 9, 'Doğa ve Kimya', 'Su kaynaklarının korunması, sert-yumuşak sular ve hava-su-toprak kirliliğine neden olan kimyasal kirleticileri değerlendirir.'],
                ['TYT.KIM.06', 10, 'Kimyanın Temel Kanunları ve Mol', 'Kütlenin korunumu, sabit oranlar, katlı oranlar kanunları ile mol kavramı hesaplamalarını yapar.'],
                ['TYT.KIM.07', 10, 'Kimyasal Tepkimeler ve Hesaplamalar', 'Kimyasal tepkime türlerini denkleştirir; sınırlayıcı bileşen, yüzde verim ve safsızlık hesaplamaları yapar.'],
                ['TYT.KIM.08', 10, 'Karışımlar', 'Homojen ve heterojen karışımları sınıflandırır; derişim hesaplamaları, koligatif özellikler ve ayırma tekniklerini uygular.'],
                ['TYT.KIM.09', 10, 'Asitler, Bazlar ve Tuzlar', 'Asit ve bazların tepkimelerini, pH değerlerini, nötralleşmeyi ve yaygın tuzların kullanım alanlarını açıklar.'],
                ['TYT.KIM.10', 10, 'Kimya Her Yerde', 'Yaygın temizlik maddeleri (sabun, deterjan), polimerler, kozmetikler, ilaçlar ve hazır gıdaların kimyasal özelliklerini değerlendirir.'],
            ],
            'Biyoloji' => [
                ['TYT.BIO.01', 9, 'Yaşam Bilimi Biyoloji', 'Canlıların ortak özelliklerini ve inorganik-organik bileşiklerin (su, mineral, karbonhidrat, lipit, protein, enzim, vitamin, nükleik asit, ATP) görevlerini açıklar.'],
                ['TYT.BIO.02', 9, 'Hücre', 'Prokaryot ve ökaryot hücre yapısını, organellerin görevlerini ve hücre zarından madde geçiş mekanizmalarını analiz eder.'],
                ['TYT.BIO.03', 9, 'Canlılar Dünyası', 'Canlıların sınıflandırılmasında kullanılan kategorileri; bakteri, arke, protista, bitki, mantar, hayvan âlemleri ile virüslerin özelliklerini ayırt eder.'],
                ['TYT.BIO.04', 10, 'Hücre Bölünmeleri', 'Mitoz ve eşeysiz üreme ile mayoz ve eşeyli üreme evrelerini, biyolojik önemlerini ve farklarını karşılaştırır.'],
                ['TYT.BIO.05', 10, 'Kalıtımın Genel İlkeleri', 'Mendel ilkeleri, eş baskınlık, çok alellilik (kan grupları), eşeye bağlı kalıtım ve soy ağacı analizlerini yapar.'],
                ['TYT.BIO.06', 10, 'Ekosistem Ekolojisi', 'Ekosistem bileşenlerini, madde ve enerji akışını, besin piramitlerini, madde döngülerini ve güncel çevre sorunlarını değerlendirir.'],
            ],
            'Tarih' => [
                ['TYT.TAR.01', 9, 'Tarih ve Zaman', 'Tarih biliminin yöntemini, kaynak türlerini, yardımcı bilim dallarını ve takvim sistemlerini kavrar.'],
                ['TYT.TAR.02', 9, 'İnsanlığın İlk Dönemleri', 'Tarih öncesi çağları, ilk medeniyet havzalarını ve İlk Çağ’da hukuk, ticaret ve yönetim yapılarını analiz eder.'],
                ['TYT.TAR.03', 9, 'İlk ve Orta Çağlarda Türk Dünyası', 'İslamiyet öncesi Türk devletlerinin (Asya Hun, Kök Türk, Uygur vb.) siyasi, sosyal, ekonomik ve kültürel özelliklerini değerlendirir.'],
                ['TYT.TAR.04', 9, 'İslam Medeniyeti ve Türk-İslam Devletleri', 'İslamiyet’in doğuşunu, Türklerin İslamiyet’i kabulünü, Karahanlı, Gazneli, Büyük Selçuklu ve Türkiye Selçuklu dönemlerini açıklar.'],
                ['TYT.TAR.05', 10, 'Beylikten Devlete ve Dünya Gücü Osmanlı', 'Osmanlı Devleti’nin kuruluşunu, yükselme sürecini, devlet yönetimi, toprak sistemi (tımar), millet sistemi ve kültür-medeniyetini analiz eder.'],
                ['TYT.TAR.06', 11, 'Değişim Çağında Avrupa ve Osmanlı', 'Avrupa’daki gelişmelerin (Coğrafi Keşifler, Rönesans, Reform, Sanayi İnkılabı, Fransız İhtilali) Osmanlı Devleti’ne etkilerini ve ıslahatları değerlendirir.'],
                ['TYT.TAR.07', 11, 'XX. Yüzyıl Başlarında Osmanlı Devleti', 'Trablusgarp, Balkan Savaşları, I. Dünya Savaşı ve Mondros Ateşkes Antlaşması sonrası gelişmeleri analiz eder.'],
                ['TYT.TAR.08', 12, 'Millî Mücadele Dönemi', 'Millî Mücadele’nin hazırlık süreci, kongreler, TBMM’nin açılışı, cepheler, Mudanya ve Lozan Barış Antlaşması’nı yorumlar.'],
                ['TYT.TAR.09', 12, 'Atatürkçülük ve Türk İnkılabı', 'Atatürk ilkelerini, Cumhuriyet dönemi inkılaplarını ve Atatürk dönemi iç-dış politika gelişmelerini değerlendirir.'],
            ],
            'Coğrafya' => [
                ['TYT.COG.01', 9, 'Doğa ve İnsan', 'Doğa-insan etkileşimini, coğrafyanın bölümlerini ve coğrafya biliminin tarihsel gelişimini kavrar.'],
                ['TYT.COG.02', 9, 'Dünya’nın Şekli ve Hareketleri', 'Dünya’nın şekli, günlük ve yıllık hareketlerinin sonuçlarını, özel tarihleri ve eksen eğikliğini analiz eder.'],
                ['TYT.COG.03', 9, 'Coğrafi Konum ve Harita Bilgisi', 'Paralel-meridyen, yerel saat, Türkiye’nin matematik/özel konumu, projeksiyonlar, ölçek ve izohips haritalarını yorumlar.'],
                ['TYT.COG.04', 9, 'Atmosfer ve İklim Bilgisi', 'Sıcaklık, basınç, rüzgârlar, nem-yağış, büyük iklim tipleri ve Türkiye’nin iklim özelliklerini analiz eder.'],
                ['TYT.COG.05', 10, 'İç ve Dış Kuvvetler', 'Levha tektoniği, orojenez, epirojenez, volkanizma, depremler ile akarsu, rüzgâr, buzul, karst ve dalga-akıntı şekillerini tanır.'],
                ['TYT.COG.06', 10, 'Su, Toprak ve Bitki Varlığı', 'Dünya’da ve Türkiye’de su kaynakları, toprak tipleri ve bitki formasyonlarının dağılışını açıklar.'],
                ['TYT.COG.07', 10, 'Nüfus, Yerleşme ve Göç', 'Nüfus piramitleri, nüfusun dağılışı, Türkiye’de nüfusun gelişimi, göç türleri ve yerleşme dokularını yorumlar.'],
                ['TYT.COG.08', 10, 'Ekonomik Faaliyetler, Bölgeler ve Ulaşım', 'Ekonomik faaliyet türlerini, bölge sınıflandırmalarını ve uluslararası ulaşım hatlarını (boğazlar, kanallar) analiz eder.'],
                ['TYT.COG.09', 10, 'Doğal Afetler ve Çevre', 'Doğal afetlerin (deprem, heyelan, sel, çığ, erozyon, orman yangını) dağılışını, nedenlerini ve korunma yollarını değerlendirir.'],
            ],
            'Felsefe' => [
                ['TYT.FEL.01', 10, 'Felsefeyi Tanıma ve Düşünme', 'Felsefi düşüncenin özelliklerini, akıl yürütme biçimlerini (tümdengelim, tümevarım, analoji) ve temel kavramlarını ayırt eder.'],
                ['TYT.FEL.02', 10, 'Varlık Felsefesi (Ontoloji)', 'Varlık felsefesinin temel problemlerini ve akımlarını (idealizm, materyalizm, düalizm, fenomenoloji) karşılaştırır.'],
                ['TYT.FEL.03', 10, 'Bilgi Felsefesi (Epistemoloji)', 'Bilginin imkânı, kaynağı ve doğruluk ölçütleri bağlamında rasyonalizm, empirizm, kritisizm, pozitivizm ve pragmatizmi analiz eder.'],
                ['TYT.FEL.04', 10, 'Bilim Felsefesi', 'Bilimsel yöntem, bilime farklı yaklaşımlar (ürün/etkinlik olarak bilim) ve bilim-felsefe ilişkisini değerlendirir.'],
                ['TYT.FEL.05', 10, 'Ahlak Felsefesi (Etik)', 'Özgürlük, sorumluluk, evrensel ahlak yasasının imkânı ve temel ahlak kuramlarını yorumlar.'],
                ['TYT.FEL.06', 10, 'Din Felsefesi', 'Tanrı’nın varlığına yönelik yaklaşımları (teizm, deizm, panteizm, agnostisizm, ateizm) ve din-felsefe farkını açıklar.'],
                ['TYT.FEL.07', 10, 'Siyaset Felsefesi', 'İktidarın kaynağı, meşruiyet, egemenlik, ideal düzen arayışları ve ütopyaları analiz eder.'],
                ['TYT.FEL.08', 10, 'Sanat Felsefesi (Estetik)', 'Güzellik kavramı, sanat kuramları (taklit, yaratma, oyun) ve estetik yargıların niteliğini değerlendirir.'],
                ['TYT.FEL.09', 11, 'Felsefe Tarihi Dönemleri', 'MÖ 6. yüzyıl-MS 2. yüzyıl, Orta Çağ, 15-17. yüzyıl, 18-19. yüzyıl ve 20. yüzyıl felsefesinin ayırt edici özelliklerini kavrar.'],
            ],
            'Din Kültürü ve Ahlak Bilgisi' => [
                ['TYT.DIN.01', 9, 'Bilgi ve İnanç', 'İslam’da bilginin kaynaklarını (selim akıl, doğru haber, salim duyular) ve iman-bilgi ilişkisini analiz eder.'],
                ['TYT.DIN.02', 9, 'Din ve İslam', 'Dinin tanımını, kaynağını, iman-İslam ilişkisini ve İslam’ın inanç esaslarını açıklar.'],
                ['TYT.DIN.03', 9, 'İslam ve İbadet', 'İbadet kavramını, mükellefin fiillerini (ef’al-i mükellefin) ve ibadet-ahlak ilişkisini değerlendirir.'],
                ['TYT.DIN.04', 9, 'Gençlik ve Değerler', 'Temel ahlaki değerleri (hikmet, iffet, şecaat, adalet) ve değerlerin oluşumunda dinin etkisini yorumlar.'],
                ['TYT.DIN.05', 10, 'Allah-İnsan İlişkisi', 'Allah’ın varlığı, birliği, isim ve sıfatları ile dua, ibadet, tövbe ve Kur’an okuma yollarını kavrar.'],
                ['TYT.DIN.06', 10, 'Hz. Muhammed ve Gençlik', 'Hz. Muhammed’in (s.a.v.) gençlerle iletişimi ve örnek sahabi gençlerin özelliklerini değerlendirir.'],
                ['TYT.DIN.07', 10, 'Din, Kültür ve Medeniyet', 'İslam medeniyetinin sanat, bilim, edebiyat ve mimariye katkılarını analiz eder.'],
                ['TYT.DIN.08', 10, 'İslam Düşüncesinde Yorumlar', 'İtikadi, siyasi ve fıkhi yorum biçimlerinin (Eş’arilik, Maturidilik, Hanefilik, Şafiilik vb.) ortaya çıkış sebeplerini açıklar.'],
            ],
        ];
    }

    private static function ayt(): array
    {
        return [
            'Matematik' => [
                ['AYT.MAT.01', 10, 'Polinomlar', 'Polinom kavramı, polinomlarda bölme, kalan ve çarpan teoremlerini kullanarak problemler çözer.'],
                ['AYT.MAT.02', 10, 'İkinci Dereceden Denklemler ve Karmaşık Sayılar', 'Diskriminant, kök-katsayı ilişkileri ve karmaşık sayılarda temel işlemleri uygular.'],
                ['AYT.MAT.03', 11, 'Fonksiyonlarda Uygulamalar ve Parabol', 'İkinci dereceden fonksiyonların (parabol) grafik, tepe noktası, simetri ekseni ve dönüşüm özelliklerini analiz eder.'],
                ['AYT.MAT.04', 11, 'İkinci Dereceden Denklem ve Eşitsizlik Sistemleri', 'İkinci dereceden bir bilinmeyenli eşitsizlikler ve eşitsizlik sistemlerinin çözüm kümesini işaret tablosuyla bulur.'],
                ['AYT.MAT.05', 10, 'Permütasyon, Kombinasyon, Binom ve Olasılık', 'Sayma yöntemleri, binom açılımı, koşullu olasılık ve bağımsız olayların olasılığını hesaplar.'],
                ['AYT.MAT.06', 11, 'Trigonometri', 'Trigonometrik fonksiyonlar, birim çember, indirgeme, kosinüs-sinüs teoremleri, toplam-fark, yarım açı formülleri ve trigonometrik denklemleri çözer.'],
                ['AYT.MAT.07', 12, 'Üstel ve Logaritmik Fonksiyonlar', 'Üstel ve logaritmik fonksiyonların özelliklerini, grafiklerini, logaritmik denklem ve eşitsizlikleri çözer.'],
                ['AYT.MAT.08', 12, 'Diziler', 'Sayı dizileri, aritmetik ve geometrik dizilerin genel terimi ile ilk n terim toplamını hesaplar.'],
                ['AYT.MAT.09', 12, 'Limit ve Süreklilik', 'Bir fonksiyonun bir noktadaki sağdan-soldan limitini, belirsizlik durumlarını (0/0) ve sürekliliğini inceler.'],
                ['AYT.MAT.10', 12, 'Türev Alma Kuralları', 'Türev kavramı, geometrik anlamı (teğet-normal), bileşke ve parametrik fonksiyonların türevini hesaplar.'],
                ['AYT.MAT.11', 12, 'Türevin Uygulamaları', 'Artan-azalan aralıklar, yerel ekstremum noktaları, maksimum-minimum problemleri ve grafik çizimi yapar.'],
                ['AYT.MAT.12', 12, 'Belirsiz İntegral', 'Belirsiz integral kurallarını ve değişken değiştirme yöntemini uygulayarak fonksiyonların ilkellerini bulur.'],
                ['AYT.MAT.13', 12, 'Belirli İntegral ve Alan Hesabı', 'Riemann toplamı, belirli integralin özellikleri ve eğriler arasında kalan bölgelerin alanını hesaplar.'],
            ],
            'Geometri' => [
                ['AYT.GEO.01', 11, 'Doğrunun Analitik İncelenmesi', 'Koordinat düzleminde doğru denklemleri, iki doğrunun birbirine göre durumları ve noktanın doğruya uzaklığını hesaplar.'],
                ['AYT.GEO.02', 11, 'Çember ve Daire', 'Çemberde teğet, kiriş, kuvvet, çemberde açı, uzunluk ve daire dilimi/parçası alan problemlerini çözer.'],
                ['AYT.GEO.03', 12, 'Çemberin Analitik İncelenmesi', 'Çemberin standart ve genel denklemini yazar; doğru ile çemberin birbirine göre durumlarını inceler.'],
                ['AYT.GEO.04', 12, 'Dönüşümlerle Geometri', 'Analitik düzlemde öteleme, dönme ve simetri (yansıma) dönüşümlerini uygular.'],
                ['AYT.GEO.05', 11, 'Uzay Geometrisi ve Katı Cisimler', 'Prizma, silindir, piramit, koni ve küre kombinasyonlarına ait alan, hacim ve en kısa yol problemlerini çözer.'],
                ['AYT.GEO.06', 11, 'Üçgen, Çokgen ve Dörtgen Uygulamaları', 'Trigonometri ve benzerlik temelli ileri düzey üçgen, çokgen ve dörtgen problemlerini çözer.'],
            ],
            'Fizik' => [
                ['AYT.FIZ.01', 11, 'Vektörler ve Bağıl Hareket', 'Vektörlerin bileşke ve bileşenlerini hesaplar; nehir problemleri ve iki boyutta bağıl hareketi analiz eder.'],
                ['AYT.FIZ.02', 11, 'Newton’un Hareket Yasaları', 'Eğik düzlem, sürtünmeli yüzey ve bağlı cisim sistemlerinde ivme ve ip gerilmesini hesaplar.'],
                ['AYT.FIZ.03', 11, 'Bir ve İki Boyutta Sabit İvmeli Hareket (Atışlar)', 'Serbest düşme, düşey, yatay ve eğik atış hareketlerinin yörünge, hız ve zaman hesaplamalarını yapar.'],
                ['AYT.FIZ.04', 11, 'Enerji ve Hareket', 'Yay potansiyel enerjisi, sürtünmeli sistemlerde mekanik enerji değişimi ve iş-enerji teoremini uygular.'],
                ['AYT.FIZ.05', 11, 'İtme ve Çizgisel Momentum', 'İtme-momentum ilişkisi, momentumun korunumu, esnek ve esnek olmayan çarpışmalar ile patlamaları analiz eder.'],
                ['AYT.FIZ.06', 11, 'Tork, Denge, Ağırlık Merkezi ve Basit Makineler', 'Kuvvetin torku, katı cisimlerin denge şartları, kütle merkezi ve basit makine sistemlerini çözer.'],
                ['AYT.FIZ.07', 11, 'Elektriksel Kuvvet, Alan, Potansiyel ve Sığa', 'Coulomb yasası, elektrik alan, elektriksel potansiyel enerji, paralel levhalar ve sığaçları analiz eder.'],
                ['AYT.FIZ.08', 11, 'Manyetizma ve Elektromanyetik İndüklenme', 'Manyetik alan, manyetik kuvvet, Faraday-Lenz indüksiyon yasası ve özindüksiyonu hesaplar.'],
                ['AYT.FIZ.09', 11, 'Alternatif Akım ve Transformatörler', 'Alternatif akım devre elemanları (direnç, bobin, kondansatör), empedans, rezonans ve transformatörleri analiz eder.'],
                ['AYT.FIZ.10', 12, 'Çembersel Hareket ve Dönme Dinamiği', 'Düzgün çembersel hareket, merkezcil kuvvet, dönerek öteleme, eylemsizlik momenti ve açısal momentumun korunumunu uygular.'],
                ['AYT.FIZ.11', 12, 'Kütle Çekim ve Kepler Yasaları', 'Genel çekim yasası, uydu yörünge hızları ve Kepler’in gezegen hareket yasalarını yorumlar.'],
                ['AYT.FIZ.12', 12, 'Basit Harmonik Hareket', 'Yay ve basit sarkaçlarda periyot, uzanım, hız, ivme ve geri çağırıcı kuvvet ilişkilerini hesaplar.'],
                ['AYT.FIZ.13', 12, 'Dalga Mekaniği', 'Su dalgalarında kırınım ve girişim, ışıkta çift yarık (Young) ve tek yarık girişimi, Doppler olayı ve elektromanyetik spektrumu analiz eder.'],
                ['AYT.FIZ.14', 12, 'Atom Fiziğine Giriş ve Radyoaktivite', 'Bohr ve modern atom modeli, uyarılma, ışıma, Büyük Patlama, temel parçacıklar ve radyoaktif bozunmaları açıklar.'],
                ['AYT.FIZ.15', 12, 'Modern Fizik ve Teknolojideki Uygulamaları', 'Özel görelilik, fotoelektrik olay, Compton saçılması, de Broglie dalga boyu, görüntüleme teknolojileri, yarı iletkenler ve lazeri değerlendirir.'],
            ],
            'Kimya' => [
                ['AYT.KIM.01', 11, 'Modern Atom Teorisi', 'Kuantum sayıları, orbital türleri, elektron dizilimi, küresel simetri ve periyodik özellikler ile yükseltgenme basamaklarını belirler.'],
                ['AYT.KIM.02', 11, 'Gazlar', 'Gaz yasaları, ideal gaz denklemi, kinetik teori, gaz karışımları, kısmi basınç ve gerçek gazların davranışını hesaplar.'],
                ['AYT.KIM.03', 11, 'Sıvı Çözeltiler ve Çözünürlük', 'Molarite, molalite, ppm, koligatif özellikler (kaynama noktası yükselmesi, donma noktası alçalması) ve çözünürlüğe etki eden faktörleri hesaplar.'],
                ['AYT.KIM.04', 11, 'Kimyasal Tepkimelerde Enerji', 'Standart oluşum entalpisi, bağ enerjileri ve Hess yasasını kullanarak tepkime entalpisini hesaplar.'],
                ['AYT.KIM.05', 11, 'Kimyasal Tepkimelerde Hız', 'Çarpışma teorisi, hız bağıntısı, mekanizmalı tepkimeler ve tepkime hızına etki eden faktörleri (derişim, sıcaklık, katalizör) analiz eder.'],
                ['AYT.KIM.06', 11, 'Kimyasal Tepkimelerde Denge', 'Denge sabitleri (Kc, Kp), denge kesri ve Le Chatelier ilkesine göre dengeye etki eden faktörleri yorumlar.'],
                ['AYT.KIM.07', 11, 'Asit-Baz Dengeleri', 'Suyun otoiyonizasyonu, pH-pOH, zayıf asit-baz iyonlaşma dengeleri (Ka, Kb), tampon çözeltiler, hidroliz ve titrasyon hesaplamalarını yapar.'],
                ['AYT.KIM.08', 11, 'Çözünürlük Dengesi (Kçç)', 'Az çözünen iyonik katıların çözünürlük çarpımını, ortak iyon etkisini ve çökelme koşullarını hesaplar.'],
                ['AYT.KIM.09', 12, 'Kimya ve Elektrik', 'Redoks tepkimeleri, galvanik hücreler (piller), Nernst eşitliği, elektroliz (Faraday yasaları) ve korozyondan korunmayı hesaplar.'],
                ['AYT.KIM.10', 12, 'Karbon Kimyasına Giriş', 'Karbonun allotropları, Lewis formülleri, hibritleşme (sp, sp2, sp3) ve VSEPR molekül geometrisini belirler.'],
                ['AYT.KIM.11', 12, 'Organik Bileşikler: Hidrokarbonlar', 'Alkan, alken, alkin ve aromatik hidrokarbonların adlandırılmasını, izomerliğini ve temel tepkimelerini analiz eder.'],
                ['AYT.KIM.12', 12, 'Organik Bileşikler: Fonksiyonel Gruplar', 'Alkoller, eterler, aldehitler, ketonlar, karboksilik asitler ve esterlerin yapı, adlandırma ve tepkimelerini kavrar.'],
                ['AYT.KIM.13', 12, 'Enerji Kaynakları ve Bilimsel Gelişmeler', 'Fosil yakıtlar, alternatif enerji kaynakları, sürdürülebilirlik ve nanoteknolojinin kimyadaki yerini değerlendirir.'],
            ],
            'Biyoloji' => [
                ['AYT.BIO.01', 11, 'Sinir Sistemi ve Duyu Organları', 'Nöron yapısı, impuls iletimi, merkezi ve çevresel sinir sistemi ile beş duyu organının yapı ve işleyişini analiz eder.'],
                ['AYT.BIO.02', 11, 'Endokrin Sistem', 'Endokrin bezleri, salgıladıkları hormonları, geri bildirim (feedback) mekanizmalarını ve hormonal rahatsızlıkları açıklar.'],
                ['AYT.BIO.03', 11, 'Destek ve Hareket Sistemi', 'Kemik, kıkırdak ve kas dokularının yapısını; kas kasılma mekanizmasını (Huxley kayan iplikler hipotezi) kavrar.'],
                ['AYT.BIO.04', 11, 'Sindirim Sistemi', 'Sindirim kanalı ve yardımcı organların görevlerini; karbonhidrat, protein ve yağların kimyasal sindirimi ile emilimini açıklar.'],
                ['AYT.BIO.05', 11, 'Dolaşım ve Bağışıklık Sistemi', 'Kalp, damarlar, kan dokusu, Starling hipotezi, lenf dolaşımı ve özgül/özgül olmayan bağışıklık mekanizmalarını analiz eder.'],
                ['AYT.BIO.06', 11, 'Solunum ve Üriner Sistem', 'Soluk alıp verme mekanizması, solunum gazlarının taşınması, nefron yapısı ve idrar oluşum basamaklarını açıklar.'],
                ['AYT.BIO.07', 11, 'Üreme Sistemi ve Embriyonik Gelişim', 'Dişi ve erkek üreme sistemi, menstrual döngü, döllenme ve embriyonik gelişim evrelerini kavrar.'],
                ['AYT.BIO.08', 11, 'Komünite ve Popülasyon Ekolojisi', 'Simbiyotik ilişkiler, süksesyon, popülasyon dinamiği, taşıma kapasitesi ve hayatta kalma eğrilerini yorumlar.'],
                ['AYT.BIO.09', 12, 'Genden Proteine ve Biyoteknoloji', 'DNA replikasyonu, RNA çeşitleri, genetik şifre, transkripsiyon-translasyon (protein sentezi) ve genetik mühendisliği uygulamalarını analiz eder.'],
                ['AYT.BIO.10', 12, 'Canlılarda Enerji Dönüşümleri', 'ATP sentezi, fotosentezin ışığa bağımlı ve ışıktan bağımsız tepkimeleri, kemosentez, oksijenli solunum ve fermantasyonu karşılaştırır.'],
                ['AYT.BIO.11', 12, 'Bitki Biyolojisi', 'Bitkisel dokular, organlar, hormonlar, tropizma-nasti hareketleri, su ve madde taşınması ile çiçekli bitkilerde eşeyli üremeyi açıklar.'],
                ['AYT.BIO.12', 12, 'Canlılar ve Çevre', 'Çevre şartlarının genetik değişimlere (adaptasyon, doğal seçilim, mutasyon, yapay seçilim) etkisini değerlendirir.'],
            ],
            'Türk Dili ve Edebiyatı' => [
                ['AYT.EDE.01', 12, 'Anlam Bilgisi ve Paragraf', 'Sözcük, cümle ve paragraf düzeyinde anlam ilişkilerini ve metin yorumlamayı çözümler.'],
                ['AYT.EDE.02', 9, 'Şiir Bilgisi ve Söz Sanatları', 'Nazım birimi, ölçü (hece, aruz, serbest), kafiye-redif, nazım biçimleri ve edebî sanatları metin üzerinde belirler.'],
                ['AYT.EDE.03', 10, 'İslamiyet Öncesi ve Geçiş Dönemi Edebiyatı', 'Destan, koşuk, sagu, sav ile Kutadgu Bilig, Divanü Lûgati’t-Türk, Atabetü’l-Hakayık ve Divan-ı Hikmet’in özelliklerini kavrar.'],
                ['AYT.EDE.04', 10, 'Halk Edebiyatı', 'Anonim, Âşık tarzı ve Dinî-Tasavvufi Halk Edebiyatı nazım biçimlerini, türlerini ve temsilcilerini tanır.'],
                ['AYT.EDE.05', 10, 'Divan Edebiyatı', 'Divan şiiri nazım biçimleri (gazel, kaside, mesnevi, rubai vb.), nesir türleri, edebî akımlar (Sebk-i Hindî vb.) ve başlıca şairleri analiz eder.'],
                ['AYT.EDE.06', 11, 'Tanzimat Dönemi Türk Edebiyatı', 'Tanzimat I. ve II. dönem şiir, roman, hikâye, tiyatro ve gazete anlayışlarını ve temsilcilerini karşılaştırır.'],
                ['AYT.EDE.07', 11, 'Servetifünun ve Fecriati Edebiyatı', 'Servetifünun ve Fecriati dönemlerinin sanat anlayışı, dil-üslup özellikleri ve önemli eserlerini çözümler.'],
                ['AYT.EDE.08', 11, 'Millî Edebiyat Dönemi', 'Yeni Lisan hareketi, Millî Edebiyat şiir, hikâye ve roman anlayışı ile bağımsız sanatçıları değerlendirir.'],
                ['AYT.EDE.09', 12, 'Cumhuriyet Dönemi Şiiri', 'Saf şiir, toplumcu gerçekçiler, Beş Hececiler, Yedi Meşaleciler, Garip (I. Yeni), İkinci Yeni ve 1960 sonrası şiir eğilimlerini ayırt eder.'],
                ['AYT.EDE.10', 12, 'Cumhuriyet Dönemi Roman ve Hikâyesi', 'Millî edebiyat zevkini sürdüren, toplumcu gerçekçi, bireyin iç dünyasını esas alan ve modernist/postmodernist anlatıyı analiz eder.'],
                ['AYT.EDE.11', 12, 'Cumhuriyet Dönemi Tiyatro ve Öğretici Metinler', 'Geleneksel Türk tiyatrosu, modern tiyatro ve deneme, eleştiri, makale, fıkra, gezi yazısı türlerinin gelişimini kavrar.'],
                ['AYT.EDE.12', 11, 'Edebî Akımlar', 'Hümanizm, klasisizm, romantizm, realizm, natüralizm, parnasizm, sembolizm, sürrealizm ve egzistansiyalizm akımlarının ayırt edici özelliklerini belirler.'],
            ],
            'Tarih' => [
                ['AYT.TAR.01', 9, 'Tarih Bilimi ve İlk Çağ Uygarlıkları', 'Tarih yazıcılığı, kronoloji, Anadolu ve Mezopotamya uygarlıkları ile İlk Çağ’da bilim, hukuk ve ticareti analiz eder.'],
                ['AYT.TAR.02', 9, 'İlk ve Orta Çağlarda Türk Dünyası', 'Orta Asya Türk devletleri, Kavimler Göçü ve Avrupa’da kurulan Türk devletlerinin siyasi ve kültürel mirasını değerlendirir.'],
                ['AYT.TAR.03', 9, 'İslam Tarihi ve İlk Türk-İslam Devletleri', 'Hz. Muhammed, Dört Halife, Emevi, Abbasi dönemleri ile Karahanlı, Gazneli, Büyük Selçuklu ve Mısır’daki Türk devletlerini analiz eder.'],
                ['AYT.TAR.04', 10, 'Yerleşme ve Devletleşme Sürecinde Selçuklu Türkiyesi', 'Malazgirt Zaferi, Anadolu’da kurulan ilk beylikler, Haçlı Seferleri ve Türkiye Selçuklu Devleti’ni değerlendirir.'],
                ['AYT.TAR.05', 10, 'Osmanlı Kuruluş, Yükselme ve Kültür-Medeniyet', 'Osmanlı siyasi gelişmeleri, devşirme-kapıkulu sistemi, divan teşkilatı, ekonomik yapı ve bilim-sanat hayatını analiz eder.'],
                ['AYT.TAR.06', 11, 'Değişen Dünya Dengeleri Karşısında Osmanlı (1595-1774)', 'XVII. ve XVIII. yüzyıl siyasi ilişkileri, Karlofça-Pasarofça-Küçük Kaynarca antlaşmaları ve Lale Devri ıslahatlarını yorumlar.'],
                ['AYT.TAR.07', 11, 'Uluslararası İlişkilerde Denge Stratejisi (1774-1914)', 'Şark Meselesi, Sened-i İttifak, Tanzimat ve Islahat Fermanları, I-II. Meşrutiyet ve fikir akımlarını analiz eder.'],
                ['AYT.TAR.08', 12, 'XX. Yüzyıl Başlarında Osmanlı ve I. Dünya Savaşı', 'Trablusgarp, Balkan Savaşları, I. Dünya Savaşı cepheleri, gizli antlaşmalar ve Mondros Ateşkesi’ni değerlendirir.'],
                ['AYT.TAR.09', 12, 'Millî Mücadele Dönemi', 'Genelgeler, kongreler, Misakımillî, I. TBMM, Kurtuluş Savaşı cepheleri, Mudanya ve Lozan Barış Antlaşması’nı analiz eder.'],
                ['AYT.TAR.10', 12, 'Atatürkçülük, İnkılaplar ve Türk Dış Politikası', 'Atatürk ilkeleri, siyasal-hukuki-eğitim-ekonomi inkılapları ve 1923-1938 arası Türk dış politikasını değerlendirir.'],
                ['AYT.TAR.11', 12, 'Çağdaş Türk ve Dünya Tarihi (I. Bölüm)', 'İki savaş arası dönem, II. Dünya Savaşı, Türkiye’nin savaş yıllarındaki politikası ve çok partili hayata geçişi analiz eder.'],
                ['AYT.TAR.12', 12, 'Çağdaş Türk ve Dünya Tarihi (II. Bölüm)', 'Soğuk Savaş, Yumuşama (Detant) dönemi, SSCB’nin dağılması, Türk Cumhuriyetleri ve küreselleşen dünyadaki gelişmeleri değerlendirir.'],
            ],
            'Coğrafya' => [
                ['AYT.COG.01', 11, 'Ekosistemler ve Madde Döngüleri', 'Biyoçeşitlilik, biyomlar, ekosistemlerin işleyişi, enerji akışı ve karbon-azot-su döngülerini analiz eder.'],
                ['AYT.COG.02', 11, 'Nüfus Politikaları ve Şehirleşme', 'Ülkelerin nüfus politikalarını, Türkiye’nin nüfus projeksiyonlarını, şehirlerin fonksiyonlarını ve küresel etki alanlarını yorumlar.'],
                ['AYT.COG.03', 11, 'Ekonomik Faaliyetler ve Doğal Kaynaklar', 'Üretim-dağıtım-tüketim süreçlerini, doğal kaynak-ekonomi ilişkisini ve gelişmişlik ölçütlerini analiz eder.'],
                ['AYT.COG.04', 11, 'Türkiye Ekonomisi: Tarım ve Hayvancılık', 'Türkiye’de ekonomi politikalarını, tarım ürünlerinin dağılışını, tarımsal verimi etkileyen faktörleri ve hayvancılık faaliyetlerini değerlendirir.'],
                ['AYT.COG.05', 11, 'Türkiye Ekonomisi: Madenler, Enerji ve Sanayi', 'Türkiye’nin maden çeşitliliğini, enerji kaynaklarını ve sanayi kollarının mekânsal dağılışını analiz eder.'],
                ['AYT.COG.06', 12, 'Türkiye’de Ulaşım, Ticaret, Turizm ve Bölgesel Kalkınma', 'Türkiye’nin ulaşım ağlarını, iç-dış ticaretini, turizm potansiyelini ve bölgesel kalkınma projelerini (GAP, DAP, DOKAP, KOP, ZBK) değerlendirir.'],
                ['AYT.COG.07', 11, 'Kültür Bölgeleri ve Medeniyetler', 'İlk medeniyet merkezlerini, büyük kültür bölgelerini ve Türk kültürünün yayılış alanlarını analiz eder.'],
                ['AYT.COG.08', 12, 'Küresel Ticaret, Uluslararası Örgütler ve Jeopolitik', 'Küresel ticaret bölgelerini, uluslararası ekonomik/siyasi örgütleri (BM, NATO, AB, OECD, OPEC vb.) ve Türkiye’nin jeopolitik önemini değerlendirir.'],
                ['AYT.COG.09', 12, 'Ekstrem Doğa Olayları ve Çevre Sorunları', 'Ekstrem doğa olaylarını, küresel çevre sorunlarını, çevre politikalarını ve doğal kaynakların sürdürülebilir kullanımını analiz eder.'],
            ],
            'Felsefe Grubu' => [
                ['AYT.FGR.01', 11, 'Psikoloji Bilimini Tanıma', 'Psikolojinin konusunu, yaklaşımlarını (davranışçı, bilişsel, psikanalitik, hümanist), alt dallarını ve araştırma yöntemlerini ayırt eder.'],
                ['AYT.FGR.02', 11, 'Psikolojinin Temel Süreçleri', 'Gelişim dönemleri, duyum-algı yasaları, güdülenme, duygu ve bilinç durumlarını analiz eder.'],
                ['AYT.FGR.03', 11, 'Öğrenme, Bellek, Düşünme ve Ruh Sağlığı', 'Öğrenme kuramlarını (koşullanma, model alma), bellek süreçlerini, zekâ, kişilik ve savunma mekanizmalarını değerlendirir.'],
                ['AYT.FGR.04', 11, 'Sosyolojiye Giriş ve Birey-Toplum', 'Sosyolojinin konusunu, yöntemlerini, sosyalleşme, statü, rol, toplumsal norm ve değer kavramlarını açıklar.'],
                ['AYT.FGR.05', 11, 'Toplumsal Yapı, Değişme, Kültür ve Kurumlar', 'Toplumsal tabakalaşma, hareketlilik, toplumsal değişme, kültür unsurları ile aile, eğitim, din, ekonomi ve siyaset kurumlarını analiz eder.'],
                ['AYT.FGR.06', 12, 'Mantığa Giriş ve Klasik Mantık', 'Akıl ilkeleri, kavram-terim, tanım, önerme türleri, karşı olum, döndürme ve kıyas kurallarını uygular.'],
                ['AYT.FGR.07', 12, 'Mantık ve Dil', 'Dilin görevleri, çok anlamlılık, anlam belirsizliği ve bilgi aktarımında mantığın işlevini çözümler.'],
                ['AYT.FGR.08', 12, 'Sembolik Mantık', 'Önermeler mantığında doğruluk tablosu, geçerlilik, tutarlılık, eş değerlik ve niceleme (yüklemler) mantığı denetlemelerini yapar.'],
            ],
            'Din Kültürü ve Ahlak Bilgisi' => [
                ['AYT.DIN.01', 11, 'Dünya ve Ahiret', 'Ahiret hayatının aşamalarını (berzah, kıyamet, ba’s, haşir, mizan, cennet-cehennem) ve dünya-ahiret dengesini kavrar.'],
                ['AYT.DIN.02', 11, 'Kur’an’a Göre Hz. Muhammed', 'Hz. Muhammed’in (s.a.v.) beşerî ve peygamberlik yönünü, tebliğ, tebyin ve teşri görevlerini analiz eder.'],
                ['AYT.DIN.03', 11, 'Kur’an’da Bazı Kavramlar', 'Hidayet, ihsan, ihlas, takva, sırat-ı müstakim, cihat ve salih amel kavramlarının anlam çerçevesini açıklar.'],
                ['AYT.DIN.04', 11, 'İnançla İlgili Meseleler', 'Tevhid inancı karşısında felsefi yaklaşımları (deizm, materyalizm, pozitivizm, sekülerizm, nihilizm, ateizm, agnostisizm) değerlendirir.'],
                ['AYT.DIN.05', 11, 'Yahudilik ve Hristiyanlık', 'Yahudilik ve Hristiyanlığın tarihçesini, inanç esaslarını, kutsal metinlerini, ibadet ve mezheplerini karşılaştırır.'],
                ['AYT.DIN.06', 12, 'İslam ve Bilim', 'İslam medeniyetinde bilim ve düşüncenin gelişimini, önemli eğitim kurumlarını ve Müslüman bilim insanlarının katkılarını değerlendirir.'],
                ['AYT.DIN.07', 12, 'Anadolu’da İslam ve Tasavvufi Yorumlar', 'Anadolu’nun İslamlaşmasında etkili olan şahsiyetleri (Yesevi, Mevlânâ, Yunus Emre, Hacı Bektaş-ı Veli, Ahi Evran) ve tasavvufi yorumları analiz eder.'],
                ['AYT.DIN.08', 12, 'Güncel Dinî Meseleler ve Hint-Çin Dinleri', 'İktisadi, sağlık ve gıda alanındaki güncel dinî meseleleri ile Hinduizm, Budizm, Konfüçyanizm ve Taoizm’in temel özelliklerini kavrar.'],
            ],
        ];
    }

    private static function kpss(): array
    {
        return [
            'Türkçe (Genel Yetenek)' => [
                ['KPSS.TR.01', 0, 'Sözcükte Anlam', 'Sözcüklerin bağlam içi anlamlarını, deyim, atasözü ve söz öbeklerinin cümleye kattığı anlamı belirler.'],
                ['KPSS.TR.02', 0, 'Cümlede Anlam', 'Cümleler arası anlam ilişkilerini, kesin yargı çıkarma, cümle birleştirme ve cümle yorumlama sorularını çözer.'],
                ['KPSS.TR.03', 0, 'Paragrafta Anlam', 'Paragrafın ana düşüncesini, yardımcı düşüncelerini, konusunu ve yazarın bakış açısını analiz eder.'],
                ['KPSS.TR.04', 0, 'Paragrafta Yapı', 'Paragraf tamamlama, düşünce akışını bozan cümle, paragraf sıralama ve anlatım tekniklerini çözümler.'],
                ['KPSS.TR.05', 0, 'Sözel Mantık ve Muhakeme', 'Verilen öncüllerden hareketle sıralama, eşleştirme, tablo kurma ve mantıksal çıkarım problemlerini çözer.'],
                ['KPSS.TR.06', 0, 'Ses Bilgisi', 'Türkçedeki ünlü ve ünsüz ses olaylarını metin üzerinde doğru biçimde tespit eder.'],
                ['KPSS.TR.07', 0, 'Yazım Kuralları', 'Güncel TDK yazım kurallarına göre yazım yanlışlarını belirler.'],
                ['KPSS.TR.08', 0, 'Noktalama İşaretleri', 'Noktalama işaretlerinin cümle içindeki görev ve doğru kullanımlarını ayırt eder.'],
                ['KPSS.TR.09', 0, 'Sözcükte Yapı ve Ekler', 'Kök, yapım eki, çekim eki ile basit, türemiş ve birleşik sözcük yapılarını çözümler.'],
                ['KPSS.TR.10', 0, 'Sözcük Türleri ve Fiilimsiler', 'İsim, sıfat, zamir, zarf, edat, bağlaç, ünlem, fiil ve fiilimsilerin işlevlerini belirler.'],
                ['KPSS.TR.11', 0, 'Cümlenin Ögeleri ve Cümle Türleri', 'Cümlenin ögelerini ve yapısına/anlamına/yüklemine göre cümle çeşitlerini ayırt eder.'],
                ['KPSS.TR.12', 0, 'Anlatım Bozuklukları', 'Anlam ve dil bilgisi kaynaklı anlatım bozukluklarını tespit eder.'],
            ],
            'Matematik ve Geometri (Genel Yetenek)' => [
                ['KPSS.MAT.01', 0, 'Temel Kavramlar ve Sayılar', 'Sayı kümeleri, ardışık sayılar, basamak analizi ve faktöriyel işlemlerini çözer.'],
                ['KPSS.MAT.02', 0, 'Bölme, Bölünebilme ve EBOB-EKOK', 'Bölme-bölünebilme kuralları, asal çarpanlar ve EBOB-EKOK problemlerini çözer.'],
                ['KPSS.MAT.03', 0, 'Rasyonel ve Ondalık Sayılar', 'Rasyonel ve ondalık sayılarla işlem yapma ve sıralama sorularını çözer.'],
                ['KPSS.MAT.04', 0, 'Basit Eşitsizlikler ve Mutlak Değer', 'Birinci dereceden eşitsizlikler ve mutlak değerli ifadelerle çözüm kümesi bulur.'],
                ['KPSS.MAT.05', 0, 'Üslü ve Köklü Sayılar', 'Üslü ve köklü ifadelerde işlem, denklem ve sıralama problemlerini çözer.'],
                ['KPSS.MAT.06', 0, 'Çarpanlara Ayırma ve Oran-Orantı', 'Özdeşliklerle sadeleştirme ile doğru, ters ve bileşik orantı problemlerini çözer.'],
                ['KPSS.MAT.07', 0, 'Denklem Çözme', 'Birinci dereceden bir ve iki bilinmeyenli denklem sistemlerini çözer.'],
                ['KPSS.MAT.08', 0, 'Sayı, Kesir ve Yaş Problemleri', 'Günlük hayat ve sınav formatındaki sayı, kesir ve yaş problemlerini modeller ve çözer.'],
                ['KPSS.MAT.09', 0, 'İşçi, Hareket, Yüzde ve Karışım Problemleri', 'İşçi-havuz, hız-hareket, yüzde, kâr-zarar ve karışım problemlerini çözer.'],
                ['KPSS.MAT.10', 0, 'Kümeler, İşlem ve Fonksiyonlar', 'Küme problemleri, tanımlı yeni işlem soruları ve fonksiyon uygulamalarını çözer.'],
                ['KPSS.MAT.11', 0, 'Permütasyon, Kombinasyon ve Olasılık', 'Temel sayma ilkeleri, permütasyon, kombinasyon ve olasılık hesaplamalarını yapar.'],
                ['KPSS.MAT.12', 0, 'Sayısal Mantık ve Tablo-Grafik Yorumlama', 'Örüntü, şekil-sayı ilişkileri, tablo/grafik okuma ve sayısal muhakeme sorularını çözer.'],
                ['KPSS.MAT.13', 0, 'Geometri: Üçgenler, Çokgenler ve Dörtgenler', 'Doğruda-üçgende açı, özel üçgenler, benzerlik, alan ile çokgen ve dörtgen problemlerini çözer.'],
                ['KPSS.MAT.14', 0, 'Geometri: Çember, Daire, Katı Cisim ve Analitik', 'Çember-daire, prizma-silindir-koni-küre ve temel analitik geometri sorularını çözer.'],
            ],
            'Tarih (Genel Kültür)' => [
                ['KPSS.TAR.01', 0, 'İslamiyet Öncesi Türk Tarihi', 'Orta Asya kültür merkezleri, İslamiyet öncesi Türk devletleri ve kültür-medeniyet özelliklerini kavrar.'],
                ['KPSS.TAR.02', 0, 'İlk Türk-İslam Devletleri ve Türkiye Tarihi', 'Karahanlı, Gazneli, Büyük Selçuklu, Anadolu’da kurulan beylikler ve Türkiye Selçuklu Devleti tarihini analiz eder.'],
                ['KPSS.TAR.03', 0, 'Osmanlı Devleti Kültür ve Uygarlığı', 'Osmanlı devlet yönetimi, ordu, hukuk, toprak, ekonomi, eğitim ve sanat-mimari teşkilatını detaylı biçimde kavrar.'],
                ['KPSS.TAR.04', 0, 'Osmanlı Kuruluş ve Yükselme Dönemi', 'Osmanlı Devleti’nin kuruluşundan Sokullu Mehmet Paşa dönemine kadar olan siyasi ve askeri gelişmeleri analiz eder.'],
                ['KPSS.TAR.05', 0, 'XVII. ve XVIII. Yüzyılda Osmanlı (Duraklama-Gerileme)', 'XVII. ve XVIII. yüzyıldaki siyasi ilişkileri, antlaşmaları ve ıslahat hareketlerini değerlendirir.'],
                ['KPSS.TAR.06', 0, 'XIX. Yüzyılda Osmanlı ve Dağılma Dönemi', 'XIX. yüzyıl siyasi olaylarını, Sened-i İttifak, Tanzimat, Islahat, I-II. Meşrutiyet ve demokratikleşme adımlarını analiz eder.'],
                ['KPSS.TAR.07', 0, 'XX. Yüzyıl Başlarında Osmanlı ve I. Dünya Savaşı', 'Trablusgarp, Balkan Savaşları, I. Dünya Savaşı cepheleri, Mondros Ateşkesi, işgaller ve cemiyetleri kavrar.'],
                ['KPSS.TAR.08', 0, 'Kurtuluş Savaşı Hazırlık Dönemi ve I. TBMM', 'Genelgeler, kongreler, Amasya Görüşmeleri, Misakımillî, I. TBMM’nin açılışı, ayaklanmalar ve Sevr Antlaşması’nı analiz eder.'],
                ['KPSS.TAR.09', 0, 'Kurtuluş Savaşı Muharebeler ve Antlaşmalar', 'Doğu, Güney ve Batı cepheleri, Mudanya Ateşkesi ve Lozan Barış Antlaşması’nın sonuçlarını değerlendirir.'],
                ['KPSS.TAR.10', 0, 'Atatürk İnkılapları ve İlkeleri', 'Siyasi, hukuki, eğitim-kültür, toplumsal ve ekonomik alandaki inkılapları Atatürk ilkeleriyle ilişkilendirir.'],
                ['KPSS.TAR.11', 0, 'Atatürk Dönemi İç ve Dış Politika', 'Çok partili hayata geçiş denemelerini, Lozan’dan kalan sorunların çözümünü ve 1923-1938 Türk dış politikasını analiz eder.'],
                ['KPSS.TAR.12', 0, 'Çağdaş Türk ve Dünya Tarihi', 'İki savaş arası dönem, II. Dünya Savaşı, Soğuk Savaş, Yumuşama dönemi ve küreselleşen dünyada Türkiye ile dünya tarihini yorumlar.'],
            ],
            'Coğrafya (Genel Kültür)' => [
                ['KPSS.COG.01', 0, 'Türkiye’nin Coğrafi Konumu', 'Türkiye’nin matematik (mutlak) ve özel (göreceli) konumunun iklim, saat, ulaşım ve jeopolitik sonuçlarını analiz eder.'],
                ['KPSS.COG.02', 0, 'Türkiye’nin Yer Şekilleri', 'Türkiye’nin jeolojik geçmişi ile dağ, plato, ova, kıyı tipleri ve iç-dış kuvvetlerin oluşturduğu yeryüzü şekillerini tanır.'],
                ['KPSS.COG.03', 0, 'Türkiye’nin Su Varlığı', 'Türkiye’nin akarsu havzaları, rejimleri, doğal-yapay gölleri, yer altı suları ve denizlerinin özelliklerini açıklar.'],
                ['KPSS.COG.04', 0, 'Türkiye’nin İklimi, Bitki Örtüsü ve Toprakları', 'Türkiye’de iklim elemanları, iklim tipleri, endemik türler dahil bitki örtüsü ve toprak tiplerinin dağılışını analiz eder.'],
                ['KPSS.COG.05', 0, 'Türkiye’de Doğal Afetler ve Çevre', 'Deprem, heyelan, erozyon, sel-taşkın, çığ ve orman yangınlarının Türkiye’deki dağılışını ve önlemlerini değerlendirir.'],
                ['KPSS.COG.06', 0, 'Türkiye’de Nüfus, Yerleşme ve Göç', 'Türkiye nüfusunun tarihsel seyri, yapısal özellikleri, dağılışı, iç-dış göçler ve kır-kent yerleşme tiplerini yorumlar.'],
                ['KPSS.COG.07', 0, 'Türkiye’de Tarım ve Hayvancılık', 'Tarım yöntemleri, tarım ürünlerinin yetişme koşulları ve dağılışı ile hayvancılık ve ormancılık faaliyetlerini analiz eder.'],
                ['KPSS.COG.08', 0, 'Türkiye’de Madenler ve Enerji Kaynakları', 'Türkiye’nin başlıca maden yatakları, işlendiği tesisler ile yenilenebilir ve yenilenemez enerji kaynaklarını kavrar.'],
                ['KPSS.COG.09', 0, 'Türkiye’de Sanayi, Ulaşım, Ticaret ve Turizm', 'Sanayi kollarının dağılışı, kara-demir-deniz-hava ulaşımı, dış ticaret yapısı ve UNESCO mirasları dahil turizm değerlerini değerlendirir.'],
                ['KPSS.COG.10', 0, 'Türkiye’nin Bölgesel Kalkınma Projeleri', 'GAP, DAP, DOKAP, KOP, YHGP ve ZBK bölgesel kalkınma projelerinin amaç ve kapsamlarını analiz eder.'],
            ],
            'Vatandaşlık Bilgisi (Genel Kültür)' => [
                ['KPSS.VAT.01', 0, 'Temel Hukuk Kavramları', 'Sosyal düzen kuralları, hukukun kaynakları, yaptırım türleri, hak kavramı, kişilik, borçlar ve ceza hukuku temel ilkelerini kavrar.'],
                ['KPSS.VAT.02', 0, 'Devlet ve Anayasa Tarihi', 'Devlet biçimleri, hükümet sistemleri, demokrasi türleri ve Türk anayasa tarihini (1808–1982) karşılaştırır.'],
                ['KPSS.VAT.03', 0, '1982 Anayasası Temel İlkeleri ve Haklar', 'Cumhuriyetin nitelikleri, temel hak ve ödevlerin sınıflandırılması, sınırlandırılması ve durdurulması esaslarını açıklar.'],
                ['KPSS.VAT.04', 0, 'Yasama Organı (TBMM)', 'TBMM’nin kuruluşu, seçim ilkeleri, milletvekilliği statüsü, yasama işlemleri, görev ve yetkileri ile denetim yollarını kavrar.'],
                ['KPSS.VAT.05', 0, 'Yürütme Organı', 'Cumhurbaşkanının seçimi, görev ve yetkileri, Cumhurbaşkanlığı kararnameleri, bakanlıklar, OHAL ve yürütme organının yapısını analiz eder.'],
                ['KPSS.VAT.06', 0, 'Yargı Organı', 'Yargı bağımsızlığı, yüksek mahkemeler (Anayasa Mahkemesi, Yargıtay, Danıştay, Uyuşmazlık Mahkemesi) ile HSK ve Sayıştay’ın görevlerini ayırt eder.'],
                ['KPSS.VAT.07', 0, 'İdare Hukuku ve İdari Yapı', 'İdare hukukunun ilkeleri, merkezden yönetim (başkent ve taşra teşkilatı) ile yerinden yönetim (mahalli ve hizmet kuruluşları) yapısını kavrar.'],
                ['KPSS.VAT.08', 0, 'Kamu Personeli ve Devlet Memurluğu', '657 sayılı Devlet Memurları Kanunu’na göre memurluğa giriş, ödev-sorumluluklar, yasaklar, haklar ve disiplin cezalarını açıklar.'],
                ['KPSS.VAT.09', 0, 'İnsan Hakları ve Uluslararası Kuruluşlar', 'İnsan haklarının tarihsel gelişimi, AİHM ve Türkiye’nin üyesi olduğu başlıca uluslararası kuruluşların işleyişini kavrar.'],
            ],
            'Güncel Bilgiler (Genel Kültür)' => [
                ['KPSS.GUN.01', 0, 'Ulusal ve Uluslararası Güncel Gelişmeler', 'Türkiye ve dünya gündeminde öne çıkan siyasi, ekonomik, bilimsel ve toplumsal gelişmeleri takip eder.'],
                ['KPSS.GUN.02', 0, 'Kültür, Sanat, Edebiyat ve Spor', 'Ulusal ve uluslararası kültür, sanat, edebiyat, sinema ve spor alanındaki önemli eser, şahsiyet ve ödülleri tanır.'],
                ['KPSS.GUN.03', 0, 'Bilim, Teknoloji ve Genel Kültür', 'Bilim ve teknoloji tarihindeki dönüm noktaları, Nobel ödülleri ve kalıcı genel kültür bilgilerini değerlendirir.'],
                ['KPSS.GUN.04', 0, 'Uluslararası Kuruluşlar ve Dünya Mirası', 'BM, UNESCO, NATO, AB, G20, Türk Devletleri Teşkilatı ve UNESCO Dünya Mirası Listesi’ndeki değerleri tanır.'],
            ],
        ];
    }
}
