<?php
/** @var array $student @var array $school @var array $academic @var array $summary */
/** @var array $subjects @var array $extracurriculars @var array $attendance */
/** @var array $homeroom @var array $principal @var string $wkBarcode @var string $ksBarcode */
/** @var string $scanHint @var bool $isEnglish @var string $reportPhase */
if (!isset($isPdf)) {
    $isPdf = false;
}
$spiritualDesc = trim((string) ($summary['spiritual_description'] ?? ''));
if ($spiritualDesc === '') {
    $spiritualDesc = $isEnglish
        ? 'Shows good spiritual attitude in daily school activities.'
        : 'Menunjukkan sikap spiritual yang baik dalam kegiatan belajar sehari-hari.';
}
$socialDesc = trim((string) ($summary['social_description'] ?? ''));
if ($socialDesc === '') {
    $socialDesc = $isEnglish
        ? 'Demonstrates cooperative and responsible social behavior.'
        : 'Menunjukkan perilaku sosial yang kooperatif dan bertanggung jawab.';
}
$homeroomNote = trim((string) ($summary['homeroom_note'] ?? ''));
if ($homeroomNote === '') {
    $homeroomNote = $isEnglish
        ? 'Keep up the learning enthusiasm and discipline.'
        : 'Pertahankan semangat belajar dan kedisiplinan.';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($reportPhase); ?> - <?php echo htmlspecialchars($student['name'] ?? ''); ?></title>
    <style><?php echo RaportMerdeka::reportStylesheet($isPdf); ?></style>
</head>
<body>
<div class="raport-wrapper">
<div class="raport-page">
    <div class="kop">
        <?php 
        $logoSrc = '';
        if (!empty($school['logo_path'])) {
            $logoFullPath = dirname(__DIR__) . '/public/' . $school['logo_path'];
            if ($isPdf && file_exists($logoFullPath)) {
                $logoSrc = $logoFullPath;
            } else {
                $logoSrc = $school['logo_url'] ?? '';
            }
        } else {
            $logoSrc = $school['logo_url'] ?? '';
        }
        if (!empty($logoSrc)): ?>
        <img src="<?php echo htmlspecialchars($logoSrc); ?>" alt="<?php echo htmlspecialchars($school['name']); ?>" class="kop-logo" width="80" />
        <?php endif; ?>
        <h1><?php echo htmlspecialchars($school['name']); ?></h1>
        <p><?php echo htmlspecialchars($school['address']); ?>, <?php echo htmlspecialchars($school['city']); ?></p>
        <p>NPSN: <?php echo htmlspecialchars($school['npsn']); ?></p>
    </div>

    <div class="title-box">
        <h3><?php echo $isEnglish ? 'STUDENT ACHIEVEMENT REPORT' : 'LAPORAN HASIL BELAJAR'; ?></h3>
        <p><strong><?php echo htmlspecialchars($reportPhase); ?></strong></p>
        <p><?php echo $isEnglish ? 'Curriculum' : 'Kurikulum'; ?>: <strong>Kurikulum Merdeka</strong></p>
    </div>

    <p class="section-title"><?php echo $isEnglish ? 'A. Student Identity' : 'A. Identitas Peserta Didik'; ?></p>
    <table class="identity-table" style="width:100%; border:none;">
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Name' : 'Nama'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><strong><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;">NIS / NISN</td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars(trim(($student['nis'] ?? '-') . ' / ' . ($student['nisn'] ?? '-'))); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'School' : 'Sekolah'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars($school['name']); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Class' : 'Kelas'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars($student['class_name'] ?? '-'); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Semester' : 'Semester'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars($academic['semester'] ?? '-'); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Academic Year' : 'Tahun Pelajaran'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars($academic['academic_year'] ?? '-'); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Place, Date of Birth' : 'Tempat, Tanggal Lahir'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars(RaportMerdeka::formatBirth($student['birth_place'] ?? null, $student['birth_date'] ?? null)); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Gender' : 'Jenis Kelamin'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars(RaportMerdeka::formatGender($student['gender'] ?? null)); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Religion' : 'Agama'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars($student['religion'] ?? '-'); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Parent/Guardian' : 'Nama Orang Tua/Wali'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars($student['parent_name'] ?? '-'); ?></td>
        </tr>
        <tr>
            <td style="width:30%; border:none;"><?php echo $isEnglish ? 'Address' : 'Alamat'; ?></td>
            <td style="width:3%; border:none;">:</td>
            <td style="width:67%; border:none;"><?php echo htmlspecialchars($student['address'] ?? '-'); ?></td>
        </tr>
    </table>

    <p class="section-title"><?php echo $isEnglish ? 'B. Attitude' : 'B. Sikap'; ?></p>
    <table class="raport-table">
        <thead>
            <tr>
                <th bgcolor="#f5f5f5" align="center" style="width:20%; font-weight:bold;"><?php echo $isEnglish ? 'Aspect' : 'Aspek'; ?></th>
                <th bgcolor="#f5f5f5" align="center" style="width:15%; font-weight:bold;"><?php echo $isEnglish ? 'Predicate' : 'Predikat'; ?></th>
                <th bgcolor="#f5f5f5" align="center" style="width:65%; font-weight:bold;"><?php echo $isEnglish ? 'Description' : 'Deskripsi'; ?></th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="width:20%;"><?php echo $isEnglish ? 'Spiritual' : 'Spiritual'; ?></td>
                <td align="center" style="width:15%;"><?php echo htmlspecialchars($summary['spiritual_predicate'] ?? '-'); ?></td>
                <td class="desc" style="width:65%;"><?php echo htmlspecialchars($spiritualDesc); ?></td>
            </tr>
            <tr>
                <td style="width:20%;"><?php echo $isEnglish ? 'Social' : 'Sosial'; ?></td>
                <td align="center" style="width:15%;"><?php echo htmlspecialchars($summary['social_predicate'] ?? '-'); ?></td>
                <td class="desc" style="width:65%;"><?php echo htmlspecialchars($socialDesc); ?></td>
            </tr>
        </tbody>
    </table>

    <p class="section-title"><?php echo $isEnglish ? 'C. Knowledge & Skills' : 'C. Pengetahuan dan Keterampilan'; ?></p>
    <table class="raport-table">
        <thead>
            <tr>
                <th bgcolor="#f5f5f5" align="center" style="width:5%; font-weight:bold;">No</th>
                <th bgcolor="#f5f5f5" align="center" style="width:25%; font-weight:bold;"><?php echo $isEnglish ? 'Subject' : 'Mata Pelajaran'; ?></th>
                <th bgcolor="#f5f5f5" align="center" style="width:10%; font-weight:bold;"><?php echo $isEnglish ? 'Score' : 'Nilai'; ?></th>
                <th bgcolor="#f5f5f5" align="center" style="width:10%; font-weight:bold;"><?php echo $isEnglish ? 'Predicate' : 'Predikat'; ?></th>
                <th bgcolor="#f5f5f5" align="center" style="width:50%; font-weight:bold;"><?php echo $isEnglish ? 'Achievement Description' : 'Deskripsi Capaian Kompetensi'; ?></th>
            </tr>
        </thead>
        <tbody>
            <?php $no = 1; foreach ($subjects as $sub): ?>
            <tr>
                <td align="center" style="width:5%;"><?php echo $no++; ?></td>
                <td style="width:25%;"><?php echo htmlspecialchars($sub['subject_name']); ?></td>
                <td align="center" style="width:10%;"><?php echo $sub['final_score'] !== null ? (int) $sub['final_score'] : '-'; ?></td>
                <td align="center" style="width:10%;"><?php echo htmlspecialchars($sub['predicate']); ?></td>
                <td class="desc" style="width:50%;"><?php echo htmlspecialchars($sub['description']); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <p class="section-title"><?php echo $isEnglish ? 'D. Extracurricular' : 'D. Ekstrakurikuler'; ?></p>
    <table class="raport-table">
        <thead>
            <tr>
                <th bgcolor="#f5f5f5" align="center" style="width:5%; font-weight:bold;">No</th>
                <th bgcolor="#f5f5f5" align="center" style="width:30%; font-weight:bold;"><?php echo $isEnglish ? 'Activity' : 'Kegiatan'; ?></th>
                <th bgcolor="#f5f5f5" align="center" style="width:65%; font-weight:bold;"><?php echo $isEnglish ? 'Description' : 'Keterangan'; ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($extracurriculars)): ?>
            <tr>
                <td colspan="3" align="center" style="width:100%;"><?php echo $isEnglish ? 'No data' : 'Belum ada data'; ?></td>
            </tr>
            <?php else: ?>
            <?php $no = 1; foreach ($extracurriculars as $ex): ?>
            <tr>
                <td align="center" style="width:5%;"><?php echo $no++; ?></td>
                <td style="width:30%;"><?php echo htmlspecialchars($ex['activity_name']); ?></td>
                <td class="desc" style="width:65%;"><?php echo htmlspecialchars($ex['description']); ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <p class="section-title"><?php echo $isEnglish ? 'E. Absence' : 'E. Ketidakhadiran'; ?></p>
    <table class="attendance-compact">
        <tr>
            <td style="width:50%;"><?php echo $isEnglish ? 'Sick' : 'Sakit'; ?></td>
            <td align="center" style="width:20%;"><?php echo (int) ($attendance['sick'] ?? 0); ?></td>
            <td style="width:30%;"><?php echo $isEnglish ? 'days' : 'hari'; ?></td>
        </tr>
        <tr>
            <td style="width:50%;"><?php echo $isEnglish ? 'Permission' : 'Izin'; ?></td>
            <td align="center" style="width:20%;"><?php echo (int) ($attendance['permission'] ?? 0); ?></td>
            <td style="width:30%;"><?php echo $isEnglish ? 'days' : 'hari'; ?></td>
        </tr>
        <tr>
            <td style="width:50%;"><?php echo $isEnglish ? 'Without notice' : 'Tanpa keterangan'; ?></td>
            <td align="center" style="width:20%;"><?php echo (int) ($attendance['absent'] ?? 0); ?></td>
            <td style="width:30%;"><?php echo $isEnglish ? 'days' : 'hari'; ?></td>
        </tr>
    </table>

    <?php if (!empty($summary['height_cm']) || !empty($summary['weight_kg'])): ?>
    <p><strong><?php echo $isEnglish ? 'Physical growth' : 'Pertumbuhan fisik'; ?>:</strong>
        <?php echo $isEnglish ? 'Height' : 'Tinggi'; ?> <?php echo htmlspecialchars((string) ($summary['height_cm'] ?? '-')); ?> cm,
        <?php echo $isEnglish ? 'Weight' : 'Berat'; ?> <?php echo htmlspecialchars((string) ($summary['weight_kg'] ?? '-')); ?> kg
    </p>
    <?php endif; ?>

    <p class="section-title"><?php echo $isEnglish ? 'F. Achievement' : 'F. Prestasi'; ?></p>
    <table class="raport-table">
        <thead>
            <tr>
                <th bgcolor="#f5f5f5" align="center" style="width:5%; font-weight:bold;">No</th>
                <th bgcolor="#f5f5f5" align="center" style="width:30%; font-weight:bold;"><?php echo $isEnglish ? 'Achievement Type' : 'Jenis Prestasi'; ?></th>
                <th bgcolor="#f5f5f5" align="center" style="width:65%; font-weight:bold;"><?php echo $isEnglish ? 'Description' : 'Keterangan'; ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($achievements)): ?>
            <tr>
                <td colspan="3" align="center" style="width:100%;"><?php echo $isEnglish ? 'No data' : 'Belum ada data'; ?></td>
            </tr>
            <?php else: ?>
            <?php $no = 1; foreach ($achievements as $ach): ?>
            <tr>
                <td align="center" style="width:5%;"><?php echo $no++; ?></td>
                <td style="width:30%;"><?php echo htmlspecialchars($ach['achievement_type']); ?></td>
                <td class="desc" style="width:65%;"><?php echo htmlspecialchars($ach['description']); ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <?php if (!empty($p5_data)): ?>
    <p class="section-title"><?php echo $isEnglish ? 'G. Pancasila Project (P5)' : 'G. Projek Penguatan Profil Pelajar Pancasila (P5)'; ?></p>
    <?php foreach ($p5_data as $p5): ?>
    <div class="p5-project-box">
        <h4 style="margin: 0 0 4px; font-size: 11pt;"><?php echo htmlspecialchars($p5['project']['title']); ?></h4>
        <p style="margin: 0 0 10px; font-size: 9.5pt; color: #555;"><strong><?php echo $isEnglish ? 'Theme' : 'Tema'; ?>:</strong> <?php echo htmlspecialchars($p5['project']['theme']); ?></p>
        <?php if (!empty($p5['project']['project_desc'])): ?>
        <p style="margin: 0 0 12px; font-size: 9.5pt; text-align: justify;"><?php echo htmlspecialchars($p5['project']['project_desc']); ?></p>
        <?php endif; ?>
        
        <table class="raport-table" style="margin-bottom: 0;">
            <thead>
                <tr>
                    <th bgcolor="#f5f5f5" align="center" style="width: 35%; font-weight:bold;"><?php echo $isEnglish ? 'Dimension' : 'Dimensi'; ?></th>
                    <th bgcolor="#f5f5f5" align="center" style="width: 15%; font-weight:bold;"><?php echo $isEnglish ? 'Score' : 'Nilai'; ?></th>
                    <th bgcolor="#f5f5f5" align="center" style="width: 50%; font-weight:bold;"><?php echo $isEnglish ? 'Description' : 'Catatan Proses'; ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach (P5Service::getDimensions() as $dimKey => $dim): 
                    $scoreData = $p5['scores'][$dimKey] ?? null;
                    if (!$scoreData || empty($scoreData['score'])) continue;
                ?>
                <tr>
                    <td style="width: 35%;"><strong><?php echo htmlspecialchars($dim['id']); ?></strong></td>
                    <td align="center" style="width: 15%;"><strong><?php echo htmlspecialchars($scoreData['score']); ?></strong></td>
                    <td class="desc" style="width: 50%;"><?php echo htmlspecialchars($scoreData['description'] ?: P5Service::getPredicateLabel($scoreData['score'])); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>

    <p class="section-title"><?php echo $isEnglish ? 'H. Homeroom Teacher Note' : 'H. Catatan Wali Kelas'; ?></p>
    <table class="note-box">
        <tr>
            <td class="desc"><?php echo nl2br(htmlspecialchars($homeroomNote)); ?></td>
        </tr>
    </table>

    <p class="place-date">
        <?php echo htmlspecialchars($school['city']); ?>, <?php echo date('d F Y'); ?>
    </p>

    <table class="signature-table" nobr="true">
        <tr>
            <td>
                <p><?php echo $isEnglish ? 'Homeroom Teacher' : 'Wali Kelas'; ?></p>
                <div class="signature-barcode">
                    <img src="<?php echo $wkBarcode; ?>" alt="QR Wali Kelas" width="80" height="80" />
                </div>
                <p class="signature-name"><?php echo htmlspecialchars($homeroom['name']); ?></p>
                <p class="signature-hint"><?php echo htmlspecialchars($scanHint); ?></p>
            </td>
            <td>
                <p><?php echo htmlspecialchars($school['principal_title']); ?></p>
                <div class="signature-barcode">
                    <img src="<?php echo $ksBarcode; ?>" alt="QR Kepala Sekolah" width="80" height="80" />
                </div>
                <p class="signature-name"><?php echo htmlspecialchars($principal['name']); ?></p>
                <p class="signature-hint"><?php echo htmlspecialchars($scanHint); ?></p>
            </td>
        </tr>
    </table>

    <p class="footer-note">
        <?php echo $isEnglish ? 'Generated by E-Raport SMP System' : 'Dokumen ini dibuat oleh Sistem E-Raport SMP'; ?>
        — <?php echo date('d/m/Y H:i'); ?>
    </p>
    </div>
</div>
</body>
</html>
