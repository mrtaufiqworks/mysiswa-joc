<?php
/**
 * Fasa semasa sesuatu projek.
 *
 * @param array $r Rekod request beserta kiraan: total_apps, pending_count, selected_count,
 *                 offer_accepted_count, submitted_count, appointed_count, accepted_count, saved_count
 * @return array [label, tindakan seterusnya, kelas lencana]
 */
function getProjectPhase(array $r) {
    if ($r['status'] === 'rejected') return ['Ditolak', 'Tiada tindakan lanjut.', 'rejected'];
    if ($r['status'] === 'pending')  return ['Menunggu Kelulusan', 'Menunggu kelulusan pentadbir.', 'pending'];
    if ($r['status'] !== 'approved') return ['Tidak Diketahui', 'Sila semak semula.', 'pending'];

    $quota = (int) $r['number_needed'];
    $total = (int) $r['total_apps'];

    if ((int) $r['appointed_count'] >= $quota) return ['Selesai', 'Kuota penuh. Tutup permohonan.', 'approved'];
    if (empty($r['poster_file']))              return ['Perlu Poster', 'Muat naik poster dan buka permohonan.', 'pending'];
    if ($total === 0) {
        return $r['is_closed']
            ? ['Belum Dibuka', 'Buka pautan permohonan.', 'cancelled']
            : ['Tiada Pemohon', 'Hebahkan poster jawatan.', 'cancelled'];
    }
    if ((int) $r['accepted_count'] >= $quota)  return ['Selesai', 'Semua dokumen lengkap.', 'approved'];
    if ((int) $r['appointed_count'] > 0)       return ['Rekod Kehadiran', 'Buka Clock In/Out.', 'selected'];
    if ((int) $r['submitted_count'] > 0)       return ['Menunggu Surat Lantikan', 'Keluarkan lantikan.', 'submitted'];
    if ((int) $r['offer_accepted_count'] > 0)  return ['Hantar ke JOC', 'Hantar senarai ke Jawatankuasa.', 'submitted'];
    if ((int) $r['selected_count'] > 0)        return ['Menunggu Jawapan Pelajar', 'Pelajar perlu terima atau tolak.', 'shortlisted'];
    if ((int) $r['pending_count'] + (int) $r['saved_count'] > 0) return ['Pemilihan Pelatih', 'Pilih atau tolak pemohon.', 'pending'];
    return ['Tiada Pemohon Aktif', 'Pastikan pautan permohonan dibuka.', 'cancelled'];
}
