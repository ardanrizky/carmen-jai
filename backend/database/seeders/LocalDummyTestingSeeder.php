<?php

namespace Database\Seeders;

use App\Models\AuditEntry;
use App\Models\AuditEntryItem;
use App\Models\AuditKriteria;
use App\Models\BahanStandar;
use App\Models\Catering;
use App\Models\CateringDailyOrder;
use App\Models\KaloriHarian;
use App\Models\KaloriHarianBahan;
use App\Models\KebersihanKantinDailyAssessment;
use App\Models\KelayakanEntry;
use App\Models\Keterlambatan;
use App\Models\KomplainCatering;
use App\Models\LaporanPerformanceBulanan;
use App\Models\LaporanPerformanceItem;
use App\Models\User;
use App\Services\KaloriCalculationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LocalDummyTestingSeeder extends Seeder
{
    /**
     * Seeder khusus pengujian lokal (idempotent) untuk seluruh 5 vendor katering aktif:
     * - AKBAR, ALVIA, ANEKA RASA (Grup A), FIAN JAYA, JIHAN (Grup B) — Pagi & Malam
     * - Periode utama 20 Nov 2026 - 19 Des 2026 (Laporan Desember 2026)
     * - Periode sebelumnya 20 Okt 2026 - 19 Nov 2026 (Laporan Performance November 2026 berstatus final)
     * - 3 akun approver dummy berjenjang (Bu Novi -> Pak Cahyo -> Pak Teguh)
     *
     * Jalankan dengan:
     *   php artisan db:seed --class=LocalDummyTestingSeeder
     */
    public function run(): void
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->command?->warn('LocalDummyTestingSeeder hanya ditujukan untuk environment local/testing.');
            return;
        }

        $now = Carbon::now();
        $adminUser = User::where('role', 'admin')->orderBy('id')->first();
        $adminId = $adminUser?->id;
        $adminName = $adminUser?->nama ?? 'Admin Lokal';

        // ---------------------------------------------------------------------
        // 1. Seed 3 akun dummy ber-role 'approver' (Bu Novi -> Pak Cahyo -> Pak Teguh)
        // ---------------------------------------------------------------------
        $approverPasswordHash = password_hash('CarmenJAI#2026!', PASSWORD_BCRYPT, ['cost' => 12]);
        $approvers = [
            [
                'username' => 'novi_approver',
                'nama' => 'Ibu Novi (Checked 1)',
                'email' => 'novi.approver@jai.local',
            ],
            [
                'username' => 'cahyo_approver',
                'nama' => 'Bapak Cahyo (Checked 2)',
                'email' => 'cahyo.approver@jai.local',
            ],
            [
                'username' => 'teguh_approver',
                'nama' => 'Bapak Teguh (Approved)',
                'email' => 'teguh.approver@jai.local',
            ],
        ];

        foreach ($approvers as $ap) {
            User::updateOrCreate(
                ['email' => $ap['email']],
                [
                    'username' => $ap['username'],
                    'nama' => $ap['nama'],
                    'role' => 'approver',
                    'is_active' => true,
                    'password_hash' => $approverPasswordHash,
                ]
            );
        }

        // ---------------------------------------------------------------------
        // 2. Ambil seluruh 5 vendor katering aktif dari master operasional
        // ---------------------------------------------------------------------
        $caterings = Catering::where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($caterings->isEmpty()) {
            $this->command?->error('Tidak ada data catering aktif. Jalankan ProductionMasterDataSeeder terlebih dahulu.');
            return;
        }

        // Mapping profil simulasi per nama vendor agar deterministik
        $profileByNama = [
            'AKBAR' => 'akbar',
            'ALVIA' => 'alvia',
            'ANEKA RASA' => 'aneka_rasa',
            'FIAN JAYA' => 'fian_jaya',
            'JIHAN' => 'jihan',
        ];

        $vendorProfiles = [];
        foreach ($caterings as $idx => $cat) {
            $upper = strtoupper(trim($cat->nama));
            $code = $profileByNama[$upper] ?? match ($idx % 5) {
                0 => 'akbar',
                1 => 'alvia',
                2 => 'aneka_rasa',
                3 => 'fian_jaya',
                default => 'jihan',
            };
            $vendorProfiles[] = [
                'catering' => $cat,
                'code' => $code,
            ];
        }

        // Bahan standar untuk kalkulasi kalori yang valid (< 900 vs >= 900 kkal)
        $nasiBahan = BahanStandar::where('nama', 'Nasi Putih')->first()
            ?? BahanStandar::where('nama', 'like', '%Nasi%')->first();
        $ayamBahan = BahanStandar::where('nama', 'Ayam')->first()
            ?? BahanStandar::where('nama', 'like', '%Ayam%')->first();
        $tahuBahan = BahanStandar::where('nama', 'like', '%Tahu%')->first()
            ?? BahanStandar::where('nama', 'like', '%Tempe%')->first();
        $sayurBahan = BahanStandar::where('nama', 'like', '%Bayam%')->first()
            ?? BahanStandar::where('nama', 'like', '%Wortel%')->first()
            ?? $tahuBahan;

        $stdNasi = $nasiBahan?->standar_kalori ?? 178.0;
        $stdAyam = $ayamBahan?->standar_kalori ?? 302.0;
        $stdTahu = $tahuBahan?->standar_kalori ?? 120.0;
        $stdSayur = $sayurBahan?->standar_kalori ?? 45.0;

        $namaNasi = $nasiBahan?->nama ?? 'Nasi Putih';
        $namaAyam = $ayamBahan?->nama ?? 'Ayam';
        $namaTahu = $tahuBahan?->nama ?? 'Tahu';
        $namaSayur = $sayurBahan?->nama ?? 'Sayur Bayam';

        $dates = [
            '2026-11-23',
            '2026-11-24',
            '2026-11-25',
            '2026-12-01',
            '2026-12-02',
        ];
        $shifts = ['Pagi', 'Malam'];

        // Map (catering_id|tanggal|shift) => KaloriHarian ID untuk link komplain
        $kaloriIdMap = [];
        $catByCode = [];

        DB::transaction(function () use (
            $vendorProfiles,
            $dates,
            $shifts,
            $adminId,
            $adminName,
            $now,
            $namaNasi,
            $stdNasi,
            $namaAyam,
            $stdAyam,
            $namaTahu,
            $stdTahu,
            $namaSayur,
            $stdSayur,
            &$kaloriIdMap,
            &$catByCode
        ) {
            foreach ($vendorProfiles as $vp) {
                /** @var Catering $cat */
                $cat = $vp['catering'];
                $code = $vp['code'];
                $catByCode[$code] = $cat;

                foreach ($dates as $dIdx => $tgl) {
                    foreach ($shifts as $shift) {
                        // ---------------------------------------------------------
                        // A. CateringDailyOrder (Pagi & Malam)
                        // ---------------------------------------------------------
                        $baseOrder = match ($code) {
                            'akbar' => ($shift === 'Pagi' ? 380 : 210),
                            'alvia' => ($shift === 'Pagi' ? 260 : 160),
                            'aneka_rasa' => ($shift === 'Pagi' ? 320 : 180),
                            'jihan' => ($shift === 'Pagi' ? 300 : 170),
                            default => ($shift === 'Pagi' ? 280 : 150), // fian_jaya
                        };

                        $dailyOrder = CateringDailyOrder::where('catering_id', $cat->id)
                            ->whereDate('tanggal', $tgl)
                            ->where('shift', $shift)
                            ->first();

                        if ($dailyOrder) {
                            $dailyOrder->jumlah_order = $baseOrder;
                            $dailyOrder->updated_by = $adminId;
                            $dailyOrder->save();
                        } else {
                            CateringDailyOrder::create([
                                'catering_id' => $cat->id,
                                'tanggal' => $tgl,
                                'shift' => $shift,
                                'jumlah_order' => $baseOrder,
                                'created_by' => $adminId,
                                'updated_by' => $adminId,
                            ]);
                        }

                        // ---------------------------------------------------------
                        // B. KelayakanEntry (13 kriteria bintang 1-5)
                        //    - akbar (~96.9%) & alvia (~92.3%): >90% -> 0% punishment
                        //    - aneka_rasa (~86.2%) & jihan (~89.2%): 85-90% -> 6% punishment
                        //    - fian_jaya (~72-74%): <85% -> 10% punishment
                        // ---------------------------------------------------------
                        $scores = match ($code) {
                            'akbar' => [
                                'nasi_kelayakan' => 5, 'nasi_rasa' => 5,
                                'lauk_kelayakan' => 5, 'lauk_rasa' => 5,
                                'sayur_kelayakan' => 5, 'sayur_rasa' => 4,
                                'sambal_kelayakan' => 5, 'sambal_rasa' => 5,
                                'kerupuk_kelayakan' => 5, 'kerupuk_rasa' => 4,
                                'buah_kelayakan' => 5, 'buah_rasa' => 5,
                                'kondisi_rantang' => 5,
                            ], // 63/65 = 96.92%
                            'alvia' => [
                                'nasi_kelayakan' => 5, 'nasi_rasa' => 4,
                                'lauk_kelayakan' => 5, 'lauk_rasa' => 5,
                                'sayur_kelayakan' => 5, 'sayur_rasa' => 4,
                                'sambal_kelayakan' => 4, 'sambal_rasa' => 5,
                                'kerupuk_kelayakan' => 5, 'kerupuk_rasa' => 4,
                                'buah_kelayakan' => 5, 'buah_rasa' => 5,
                                'kondisi_rantang' => 5,
                            ], // 60/65 = 92.31%
                            'jihan' => [
                                'nasi_kelayakan' => 5, 'nasi_rasa' => 4,
                                'lauk_kelayakan' => 4, 'lauk_rasa' => 5,
                                'sayur_kelayakan' => 4, 'sayur_rasa' => 4,
                                'sambal_kelayakan' => 5, 'sambal_rasa' => 4,
                                'kerupuk_kelayakan' => 5, 'kerupuk_rasa' => 4,
                                'buah_kelayakan' => 5, 'buah_rasa' => 4,
                                'kondisi_rantang' => 5,
                            ], // 58/65 = 89.23%
                            'aneka_rasa' => [
                                'nasi_kelayakan' => 5, 'nasi_rasa' => 4,
                                'lauk_kelayakan' => 4, 'lauk_rasa' => 4,
                                'sayur_kelayakan' => 4, 'sayur_rasa' => 4,
                                'sambal_kelayakan' => 5, 'sambal_rasa' => 4,
                                'kerupuk_kelayakan' => 4, 'kerupuk_rasa' => 4,
                                'buah_kelayakan' => 5, 'buah_rasa' => 4,
                                'kondisi_rantang' => 5,
                            ], // 56/65 = 86.15%
                            default => [
                                'nasi_kelayakan' => 4, 'nasi_rasa' => 3,
                                'lauk_kelayakan' => 4, 'lauk_rasa' => 3,
                                'sayur_kelayakan' => 3, 'sayur_rasa' => 3,
                                'sambal_kelayakan' => 4, 'sambal_rasa' => 4,
                                'kerupuk_kelayakan' => 4, 'kerupuk_rasa' => 4,
                                'buah_kelayakan' => 4, 'buah_rasa' => 4,
                                'kondisi_rantang' => ($dIdx % 2 === 0 ? 4 : 3),
                            ], // 48/65 = 73.85% atau 47/65 = 72.31%
                        };

                        $kelayakan = KelayakanEntry::where('catering_id', $cat->id)
                            ->whereDate('tanggal', $tgl)
                            ->where('shift', $shift)
                            ->first();

                        if ($kelayakan) {
                            $kelayakan->fill($scores);
                            $kelayakan->save();
                        } else {
                            KelayakanEntry::create(array_merge([
                                'catering_id' => $cat->id,
                                'tanggal' => $tgl,
                                'shift' => $shift,
                            ], $scores));
                        }

                        // ---------------------------------------------------------
                        // C. KaloriHarian + KaloriHarianBahan + MinusEntry
                        //    5 kasus Kalori Minus (< 900 kkal):
                        //    - aneka_rasa: 2026-11-24 Pagi (tdk berturut)
                        //    - fian_jaya : 2026-11-24 Malam, 2026-11-25 Malam (2x berturut), 2026-12-01 Pagi (tdk berturut)
                        //    - jihan     : 2026-12-02 Malam (tdk berturut)
                        // ---------------------------------------------------------
                        $isMinusCase = (
                            ($code === 'aneka_rasa' && $tgl === '2026-11-24' && $shift === 'Pagi') ||
                            ($code === 'fian_jaya' && $tgl === '2026-11-24' && $shift === 'Malam') ||
                            ($code === 'fian_jaya' && $tgl === '2026-11-25' && $shift === 'Malam') ||
                            ($code === 'fian_jaya' && $tgl === '2026-12-01' && $shift === 'Pagi') ||
                            ($code === 'jihan' && $tgl === '2026-12-02' && $shift === 'Malam')
                        );

                        $kh = KaloriHarian::where('catering_id', $cat->id)
                            ->whereDate('tanggal', $tgl)
                            ->where('shift', $shift)
                            ->first();

                        if ($kh) {
                            $kh->jenis_masakan = 'SAYUR TIDAK BERSANTAN';
                            $kh->nama_masakan_nasi = 'Nasi Putih';
                            $kh->nama_masakan_sayur = $isMinusCase ? 'Sayur Bening (Porsi Kurang)' : 'Sayur Sop Segar';
                            $kh->save();
                        } else {
                            $kh = KaloriHarian::create([
                                'catering_id' => $cat->id,
                                'tanggal' => $tgl,
                                'shift' => $shift,
                                'jenis_masakan' => 'SAYUR TIDAK BERSANTAN',
                                'nama_masakan_nasi' => 'Nasi Putih',
                                'nama_masakan_sayur' => $isMinusCase ? 'Sayur Bening (Porsi Kurang)' : 'Sayur Sop Segar',
                            ]);
                        }

                        $kaloriIdMap["{$cat->id}|{$tgl}|{$shift}"] = $kh->id;

                        KaloriHarianBahan::where('kalori_harian_id', $kh->id)->delete();

                        $wNasi = $isMinusCase ? 190.0 : 250.0;
                        $wAyam = $isMinusCase ? 95.0 : 140.0;
                        $wTahu = $isMinusCase ? 45.0 : 75.0;
                        $wSayur = $isMinusCase ? 70.0 : 90.0;

                        $bahanList = [
                            [
                                'kalori_harian_id' => $kh->id,
                                'kategori' => 'Nasi',
                                'item_role' => 'NASI/MIE',
                                'nama_bahan' => $namaNasi,
                                'standar_kalori' => $stdNasi,
                                'standar_berat' => $wNasi,
                                'berat_aktual' => $wNasi,
                                'preset_name' => null,
                            ],
                            [
                                'kalori_harian_id' => $kh->id,
                                'kategori' => 'Lauk',
                                'item_role' => 'LAUK UTAMA',
                                'nama_bahan' => $namaAyam,
                                'standar_kalori' => $stdAyam,
                                'standar_berat' => $wAyam,
                                'berat_aktual' => $wAyam,
                                'preset_name' => null,
                            ],
                            [
                                'kalori_harian_id' => $kh->id,
                                'kategori' => 'Lauk',
                                'item_role' => 'LAUK PENDAMPING 1',
                                'nama_bahan' => $namaTahu,
                                'standar_kalori' => $stdTahu,
                                'standar_berat' => $wTahu,
                                'berat_aktual' => $wTahu,
                                'preset_name' => null,
                            ],
                            [
                                'kalori_harian_id' => $kh->id,
                                'kategori' => 'Sayur',
                                'item_role' => 'SAYUR',
                                'nama_bahan' => $namaSayur,
                                'standar_kalori' => $stdSayur,
                                'standar_berat' => $wSayur,
                                'berat_aktual' => $wSayur,
                                'preset_name' => null,
                            ],
                        ];

                        $bahanModels = [];
                        foreach ($bahanList as $bRow) {
                            $bahanModels[] = KaloriHarianBahan::create($bRow);
                        }

                        $calcKalori = KaloriCalculationService::hitungKaloriHarian($bahanModels);
                        KaloriCalculationService::syncKaloriHarianToMinus($kh, $calcKalori, $bahanModels);

                        if (!$calcKalori['mencapai']) {
                            $minus = \App\Models\MinusEntry::where('kalori_harian_id', $kh->id)->first();
                            if ($minus) {
                                $minus->problem = 'Berat nasi dan lauk utama di bawah standar gramasi porsi.';
                                $minus->perbaikan = 'Evaluasi ulang penimbangan porsi oleh katering ' . $cat->nama . '.';
                                $minus->status_pengisian = 'sudah_dilengkapi';
                                $minus->save();
                            }
                        }

                        // ---------------------------------------------------------
                        // D. KebersihanKantinDailyAssessment (status = 'final')
                        // ---------------------------------------------------------
                        $kondisiKebersihan = match ($code) {
                            'akbar', 'alvia' => 'bersih',
                            'aneka_rasa' => ($dIdx === 2 && $shift === 'Malam' ? 'tidak_rapi' : 'bersih'),
                            'jihan' => ($dIdx === 4 && $shift === 'Pagi' ? 'tidak_rapi' : 'bersih'),
                            default => ($dIdx === 3 && $shift === 'Pagi' ? 'kotor' : 'tidak_rapi'), // fian_jaya
                        };

                        $keb = KebersihanKantinDailyAssessment::where('catering_id', $cat->id)
                            ->whereDate('tanggal', $tgl)
                            ->where('shift', $shift)
                            ->first();

                        $kebPayload = [
                            'kondisi_kebersihan' => $kondisiKebersihan,
                            'pelanggaran_rantang_tidak_langsung_masuk_mobil' => false,
                            'pelanggaran_buka_pilah_rantang_sisa_di_jai' => false,
                            'pelanggaran_memberi_makan_kucing' => false,
                            'catatan' => 'Data simulasi lokal periode Des 2026',
                            'status' => 'final',
                            'created_by' => $adminId,
                            'updated_by' => $adminId,
                            'finalized_by' => $adminId,
                            'finalized_at' => $now,
                        ];

                        if ($keb) {
                            $keb->fill($kebPayload);
                            $keb->save();
                        } else {
                            KebersihanKantinDailyAssessment::create(array_merge([
                                'catering_id' => $cat->id,
                                'tanggal' => $tgl,
                                'shift' => $shift,
                            ], $kebPayload));
                        }
                    }
                }

                // ---------------------------------------------------------
                // E. AuditEntry + AuditEntryItem (status = 'final')
                // ---------------------------------------------------------
                $auditTanggal = '2026-12-05';
                $audit = AuditEntry::where('catering_id', $cat->id)
                    ->whereDate('tanggal', $auditTanggal)
                    ->first();

                $isNoFinding = in_array($code, ['akbar', 'alvia'], true);

                if ($audit) {
                    $audit->assessment_mode = 'findings_v1';
                    $audit->status = 'final';
                    $audit->is_tanpa_temuan = $isNoFinding;
                    $audit->catatan_umum = 'Audit dapur simulasi periode Desember 2026 - ' . $cat->nama;
                    $audit->created_by = $adminId;
                    $audit->finalized_by = $adminId;
                    $audit->created_by_name_snapshot = $adminName;
                    $audit->finalized_by_name_snapshot = $adminName;
                    $audit->finalized_at = $now;
                    $audit->save();
                } else {
                    $audit = AuditEntry::create([
                        'catering_id' => $cat->id,
                        'tanggal' => $auditTanggal,
                        'assessment_mode' => 'findings_v1',
                        'status' => 'final',
                        'is_tanpa_temuan' => $isNoFinding,
                        'catatan_umum' => 'Audit dapur simulasi periode Desember 2026 - ' . $cat->nama,
                        'created_by' => $adminId,
                        'finalized_by' => $adminId,
                        'created_by_name_snapshot' => $adminName,
                        'finalized_by_name_snapshot' => $adminName,
                        'finalized_at' => $now,
                    ]);
                }

                $allKriteria = AuditKriteria::orderBy('id')->get();
                AuditEntryItem::where('audit_entry_id', $audit->id)->delete();

                $failCount = match ($code) {
                    'akbar' => 1,   // ~98% -> Grade A (0% punishment, score 10)
                    'alvia' => 2,   // ~96% -> Grade A (0% punishment, score 10)
                    'aneka_rasa' => 6, // ~89% -> Grade B (4% punishment, score 8)
                    'jihan' => 7,   // ~87% -> Grade B (4% punishment, score 8)
                    default => 12,  // fian_jaya ~78% -> Grade C (6% punishment, score 6)
                };

                foreach ($allKriteria as $kIdx => $kriteria) {
                    $isChecked = $kIdx >= $failCount;
                    AuditEntryItem::create([
                        'audit_entry_id' => $audit->id,
                        'audit_kriteria_id' => $kriteria->id,
                        'tercentang' => $isChecked,
                        'nama_kriteria_snapshot' => $kriteria->deskripsi,
                        'kategori_snapshot' => $kriteria->kategori,
                        'material_snapshot' => $kriteria->material,
                        'sisi_snapshot' => $kriteria->sisi,
                        'point_snapshot' => $kriteria->point,
                    ]);
                }
            }

            // -----------------------------------------------------------------
            // F. Data Keterlambatan (periode 20 Nov - 19 Des 2026)
            // -----------------------------------------------------------------
            $fallbackCat = $vendorProfiles[0]['catering'];
            $terlambatCases = [
                [
                    'catering' => $catByCode['aneka_rasa'] ?? $fallbackCat,
                    'tanggal' => '2026-11-25',
                    'shift' => 'Pagi',
                    'menit' => 8,
                    'kategori' => '6-10',
                    'komentar' => 'Kendala kemacetan rute pengiriman pagi',
                ],
                [
                    'catering' => $catByCode['fian_jaya'] ?? $fallbackCat,
                    'tanggal' => '2026-11-24',
                    'shift' => 'Pagi',
                    'menit' => 20,
                    'kategori' => '11-30',
                    'komentar' => 'Armada pengiriman terlambat berangkat dari dapur',
                ],
                [
                    'catering' => $catByCode['fian_jaya'] ?? $fallbackCat,
                    'tanggal' => '2026-12-02',
                    'shift' => 'Malam',
                    'menit' => 45,
                    'kategori' => '31-60',
                    'komentar' => 'Ban kendaraan operasional bocor saat pengiriman malam',
                ],
                [
                    'catering' => $catByCode['jihan'] ?? $fallbackCat,
                    'tanggal' => '2026-12-01',
                    'shift' => 'Pagi',
                    'menit' => 4,
                    'kategori' => '1-5',
                    'komentar' => 'Antrean bongkar muat area kantin pagi',
                ],
            ];

            foreach ($terlambatCases as $tc) {
                $cat = $tc['catering'];
                $rec = Keterlambatan::where('catering_id', $cat->id)
                    ->whereDate('tanggal', $tc['tanggal'])
                    ->where('shift', $tc['shift'])
                    ->first();

                $payload = [
                    'is_terlambat' => true,
                    'status_pengiriman' => 'terlambat',
                    'menit_terlambat' => $tc['menit'],
                    'kategori' => $tc['kategori'],
                    'komentar' => $tc['komentar'],
                ];

                if ($rec) {
                    $rec->fill($payload);
                    $rec->save();
                } else {
                    Keterlambatan::create(array_merge([
                        'catering_id' => $cat->id,
                        'tanggal' => $tc['tanggal'],
                        'shift' => $tc['shift'],
                    ], $payload));
                }
            }

            // -----------------------------------------------------------------
            // G. Data Komplain Catering (berbagai jenis komplain)
            // -----------------------------------------------------------------
            $komplainCases = [
                [
                    'catering' => $catByCode['alvia'] ?? $fallbackCat,
                    'tanggal' => '2026-12-01',
                    'shift' => 'Pagi',
                    'menu' => 'Nasi Putih, Ayam, Tahu, Sayur Sop',
                    'keterangan' => 'Kemasan sambal kurang rapat sehingga bocor sedikit',
                ],
                [
                    'catering' => $catByCode['aneka_rasa'] ?? $fallbackCat,
                    'tanggal' => '2026-11-24',
                    'shift' => 'Pagi',
                    'menu' => 'Nasi Putih, Ayam, Tahu, Sayur Bening',
                    'keterangan' => 'Rasa sayur terlalu asin dan kuah kurang hangat',
                ],
                [
                    'catering' => $catByCode['fian_jaya'] ?? $fallbackCat,
                    'tanggal' => '2026-11-23',
                    'shift' => 'Pagi',
                    'menu' => 'Nasi Putih, Ayam, Tahu, Sayur Sop',
                    'keterangan' => 'Nasi agak keras dan kurang matang merata',
                ],
                [
                    'catering' => $catByCode['fian_jaya'] ?? $fallbackCat,
                    'tanggal' => '2026-11-25',
                    'shift' => 'Malam',
                    'menu' => 'Nasi Putih, Ayam, Tahu, Sayur Bening',
                    'keterangan' => 'Porsi lauk utama tidak sesuai standar gramasi',
                ],
                [
                    'catering' => $catByCode['fian_jaya'] ?? $fallbackCat,
                    'tanggal' => '2026-12-01',
                    'shift' => 'Pagi',
                    'menu' => 'Nasi Putih, Ayam, Tahu, Sayur Bening',
                    'keterangan' => 'Kebersihan wadah rantang kurang bersih / berminyak',
                ],
                [
                    'catering' => $catByCode['jihan'] ?? $fallbackCat,
                    'tanggal' => '2026-11-25',
                    'shift' => 'Pagi',
                    'menu' => 'Nasi Putih, Ayam, Tahu, Sayur Sop',
                    'keterangan' => 'Buah kurang segar pada beberapa porsi shift pagi',
                ],
            ];

            foreach ($komplainCases as $kc) {
                $cat = $kc['catering'];
                $srcId = $kaloriIdMap["{$cat->id}|{$kc['tanggal']}|{$kc['shift']}"] ?? 1;

                $existing = KomplainCatering::where('catering_id', $cat->id)
                    ->whereDate('tanggal', $kc['tanggal'])
                    ->where('shift', $kc['shift'])
                    ->where('keterangan', $kc['keterangan'])
                    ->first();

                if (!$existing) {
                    KomplainCatering::create([
                        'catering_id' => $cat->id,
                        'tanggal' => $kc['tanggal'],
                        'shift' => $kc['shift'],
                        'source_report_id' => $srcId,
                        'menu_snapshot' => $kc['menu'],
                        'foto_path' => null,
                        'keterangan' => $kc['keterangan'],
                        'created_by' => $adminId,
                    ]);
                }
            }

            // -----------------------------------------------------------------
            // H. Periode Sebelumnya (20 Okt 2026 - 19 Nov 2026 / Laporan November 2026)
            //    LaporanPerformanceBulanan berstatus 'final' untuk seluruh 5 vendor
            // -----------------------------------------------------------------
            $prevStart = '2026-10-20';
            $prevEnd = '2026-11-19';
            $prevItemsSeed = [
                'akbar' => ['terlambat' => 30.0, 'kelayakan' => 20.0, 'kalori' => 15.0, 'komplain' => 15.0, 'audit' => 10.0, 'kebersihan' => 10.0, 'kondisi' => 'bersih', 'total' => 100.0, 'grade' => 'A', 'action' => 'Good'],
                'alvia' => ['terlambat' => 30.0, 'kelayakan' => 20.0, 'kalori' => 15.0, 'komplain' => 12.0, 'audit' => 10.0, 'kebersihan' => 10.0, 'kondisi' => 'bersih', 'total' => 97.0, 'grade' => 'A', 'action' => 'Good'],
                'aneka_rasa' => ['terlambat' => 20.0, 'kelayakan' => 20.0, 'kalori' => 12.0, 'komplain' => 12.0, 'audit' => 8.0, 'kebersihan' => 8.0, 'kondisi' => 'tidak_rapi', 'total' => 80.0, 'grade' => 'C', 'action' => 'Diberikan surat teguran; evaluasi kontrak catering jika terjadi dua bulan berturut-turut'],
                'jihan' => ['terlambat' => 20.0, 'kelayakan' => 20.0, 'kalori' => 12.0, 'komplain' => 12.0, 'audit' => 8.0, 'kebersihan' => 10.0, 'kondisi' => 'bersih', 'total' => 82.0, 'grade' => 'B', 'action' => 'Standard'],
                'fian_jaya' => ['terlambat' => 10.0, 'kelayakan' => 10.0, 'kalori' => 8.0, 'komplain' => 8.0, 'audit' => 6.0, 'kebersihan' => 6.0, 'kondisi' => 'kotor', 'total' => 48.0, 'grade' => 'D', 'action' => 'Evaluasi Kontrak Catering'],
            ];

            $snapshotCaterings = [];
            foreach ($vendorProfiles as $vp) {
                $cat = $vp['catering'];
                $ps = $prevItemsSeed[$vp['code']] ?? $prevItemsSeed['akbar'];
                $snapshotCaterings[] = [
                    'catering_id' => $cat->id,
                    'catering_nama' => $cat->nama,
                    'total_score' => $ps['total'],
                    'grade' => $ps['grade'],
                    'action' => $ps['action'],
                ];
            }

            $prevReport = LaporanPerformanceBulanan::where('bulan_laporan', 11)
                ->where('tahun_laporan', 2026)
                ->first();

            $prevSnapshot = json_encode([
                'bulan_laporan' => 11,
                'tahun_laporan' => 2026,
                'periode_mulai' => $prevStart,
                'periode_selesai' => $prevEnd,
                'nama_periode' => '20 Oktober - 19 November 2026',
                'is_complete' => true,
                'total_caterings' => count($vendorProfiles),
                'caterings' => $snapshotCaterings,
            ], JSON_UNESCAPED_UNICODE);

            if ($prevReport) {
                $prevReport->periode_mulai = $prevStart;
                $prevReport->periode_selesai = $prevEnd;
                $prevReport->nama_periode = '20 Oktober - 19 November 2026';
                $prevReport->tanggal_dibuat = '2026-11-20';
                $prevReport->status = 'final';
                $prevReport->rule_version = '2025_v1';
                $prevReport->summary_snapshot = $prevSnapshot;
                $prevReport->total_caterings = count($vendorProfiles);
                $prevReport->notes = 'Laporan Performance final November 2026 (simulasi data periode_lalu 5 vendor)';
                $prevReport->created_by = $adminId;
                $prevReport->finalized_by = $adminId;
                $prevReport->finalized_at = Carbon::parse('2026-11-20 10:00:00');
                $prevReport->save();
            } else {
                $prevReport = LaporanPerformanceBulanan::create([
                    'bulan_laporan' => 11,
                    'tahun_laporan' => 2026,
                    'periode_mulai' => $prevStart,
                    'periode_selesai' => $prevEnd,
                    'nama_periode' => '20 Oktober - 19 November 2026',
                    'tanggal_dibuat' => '2026-11-20',
                    'status' => 'final',
                    'rule_version' => '2025_v1',
                    'summary_snapshot' => $prevSnapshot,
                    'total_caterings' => count($vendorProfiles),
                    'notes' => 'Laporan Performance final November 2026 (simulasi data periode_lalu 5 vendor)',
                    'created_by' => $adminId,
                    'finalized_by' => $adminId,
                    'finalized_at' => Carbon::parse('2026-11-20 10:00:00'),
                ]);
            }

            foreach ($vendorProfiles as $vp) {
                $cat = $vp['catering'];
                $ps = $prevItemsSeed[$vp['code']] ?? $prevItemsSeed['akbar'];
                $subtotal5 = $ps['terlambat'] + $ps['kelayakan'] + $ps['kalori'] + $ps['komplain'] + $ps['audit'];

                LaporanPerformanceItem::updateOrCreate(
                    [
                        'laporan_id' => $prevReport->id,
                        'catering_id' => $cat->id,
                    ],
                    [
                        'score_terlambat' => $ps['terlambat'],
                        'score_kelayakan' => $ps['kelayakan'],
                        'score_kalori' => $ps['kalori'],
                        'score_komplain' => $ps['komplain'],
                        'score_audit' => $ps['audit'],
                        'score_kebersihan' => $ps['kebersihan'],
                        'kebersihan_kondisi' => $ps['kondisi'],
                        'subtotal_5_komponen' => $subtotal5,
                        'total_score' => $ps['total'],
                        'grade' => $ps['grade'],
                        'action' => $ps['action'],
                        'score_bulan_lalu' => null,
                        'grade_bulan_lalu' => null,
                        'previous_data_json' => '{}',
                        'raw_data_json' => json_encode($ps, JSON_UNESCAPED_UNICODE),
                    ]
                );
            }
        });

        $this->command?->info('LocalDummyTestingSeeder (5 vendor penuh) selesai dijalankan (idempotent).');
    }
}
