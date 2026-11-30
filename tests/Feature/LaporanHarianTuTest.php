<?php

namespace Tests\Feature;

use App\Exports\LaporanHarianTuExport;
use App\Models\Absensi;
use App\Models\LaporanHarianTu;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LaporanHarianTuTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-11-12';
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Carbon::setTestNow(self::TODAY . ' 16:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createUser(string $role = 'tata-usaha'): User
    {
        return User::factory()->create([
            'user_id' => uniqid('user_'),
            'role' => $role,
            'no_induk' => fake()->unique()->numerify('##########'),
        ]);
    }

    private function createCompletedAttendance(User $user, string $date = self::TODAY, string $status = 'hadir'): Absensi
    {
        return Absensi::create([
            'user_id' => $user->user_id,
            'tgl_masuk' => $date,
            'tgl_pulang' => $date,
            'jam_masuk' => '07:00:00',
            'jam_pulang' => '16:00:00',
            'keterangan_masuk' => $status,
            'keterangan_pulang' => $status === 'dinas luar' ? 'dinas luar' : 'normal',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'lama_menit' => 75,
            'kategori' => 'Tata usaha',
            'uraian_pekerjaan' => 'Mengarsipkan dokumen dan memproses surat masuk.',
            'status_pekerjaan' => 'selesai',
            'dokumentasi_link' => 'https://example.com/dokumentasi',
        ], $overrides);
    }

    #[Test]
    public function tu_can_submit_one_report_after_clocking_out_and_check_its_status(): void
    {
        $user = $this->createUser();
        $attendance = $this->createCompletedAttendance($user);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/laporan/harian/status')
            ->assertOk()
            ->assertJsonPath('presensi_pulang_selesai', true)
            ->assertJsonPath('sudah_mengisi_laporan', false)
            ->assertJsonPath('dapat_mengisi_laporan', true);

        $this->postJson('/api/v1/laporan/harian', $this->payload())
            ->assertCreated()
            ->assertJsonPath('message', 'Laporan harian berhasil disimpan.')
            ->assertJsonPath('data.absensi_id', $attendance->id)
            ->assertJsonPath('data.tanggal', self::TODAY)
            ->assertJsonPath('data.lama_menit', 75);

        $this->assertDatabaseCount('laporan_harian_tu', 1);
        $this->getJson('/api/v1/laporan/harian/status')
            ->assertOk()
            ->assertJsonPath('sudah_mengisi_laporan', true)
            ->assertJsonPath('dapat_mengisi_laporan', false);
        $this->postJson('/api/v1/laporan/harian', $this->payload())->assertStatus(409);
    }

    #[Test]
    public function report_requires_a_same_day_completed_attendance_and_tu_role(): void
    {
        $tu = $this->createUser();
        $this->actingAs($tu, 'sanctum');
        $this->getJson('/api/v1/laporan/harian/status')
            ->assertOk()->assertJsonPath('dapat_mengisi_laporan', false);
        $this->postJson('/api/v1/laporan/harian', $this->payload())->assertForbidden();

        $otherRole = $this->createUser('guru');
        $this->actingAs($otherRole, 'sanctum')
            ->getJson('/api/v1/laporan/harian/status')->assertForbidden();
    }

    #[Test]
    public function report_can_use_either_uploaded_documentation_or_a_link(): void
    {
        $user = $this->createUser();
        $this->createCompletedAttendance($user);
        $payload = $this->payload([
            'kategori' => 'lainnya',
            'kategori_lainnya' => 'Administrasi kegiatan',
            'status_pekerjaan' => 'lainnya',
            'status_lainnya' => 'Menunggu persetujuan',
        ]);
        unset($payload['dokumentasi_link']);
        $payload['dokumentasi_foto'] = UploadedFile::fake()->createWithContent(
            'dokumentasi.png',
            base64_decode(self::PNG)
        );

        $response = $this->actingAs($user, 'sanctum')
            ->post('/api/v1/laporan/harian', $payload, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.kategori_lainnya', 'Administrasi kegiatan')
            ->assertJsonPath('data.status_lainnya', 'Menunggu persetujuan');

        $path = $response->json('data.dokumentasi_foto');
        $this->assertNotEmpty($path);
        Storage::disk('public')->assertExists($path);
    }

    #[Test]
    public function documentation_must_be_one_valid_photo_or_url_and_other_values_are_validated(): void
    {
        $user = $this->createUser();
        $this->createCompletedAttendance($user);
        $this->actingAs($user, 'sanctum');

        $this->postJson('/api/v1/laporan/harian', $this->payload([
            'dokumentasi_link' => null,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['dokumentasi_foto', 'dokumentasi_link']);

        $both = $this->payload();
        $both['dokumentasi_foto'] = UploadedFile::fake()->createWithContent('dokumentasi.png', base64_decode(self::PNG));
        $this->post('/api/v1/laporan/harian', $both, ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['dokumentasi_foto']);

        $this->postJson('/api/v1/laporan/harian', $this->payload([
            'lama_menit' => 0,
            'kategori' => 'lainnya',
            'status_pekerjaan' => 'lainnya',
        ]))->assertUnprocessable()
            ->assertJsonValidationErrors(['lama_menit', 'kategori_lainnya', 'status_lainnya']);
    }

    #[Test]
    public function monthly_export_uses_the_template_and_has_one_row_per_calendar_day(): void
    {
        $user = $this->createUser();
        $this->createCompletedAttendance($user, '2026-11-12');
        LaporanHarianTu::create([
            'user_id' => $user->user_id,
            'absensi_id' => Absensi::where('user_id', $user->user_id)->value('id'),
            'tanggal' => '2026-11-12',
            'lama_menit' => 75,
            'kategori' => 'lainnya',
            'kategori_lainnya' => 'Administrasi kegiatan',
            'uraian_pekerjaan' => 'Mencatat dan mengarsipkan kegiatan.',
            'status_pekerjaan' => 'lainnya',
            'status_lainnya' => 'Menunggu persetujuan',
            'dokumentasi_link' => 'https://example.com/laporan',
        ]);

        $export = app(LaporanHarianTuExport::class)->buildSpreadsheet($user, 11, 2026);
        $sheet = $export->getSheetByName('Identitas Laporan');

        $this->assertSame(30, $sheet->getCell('A38')->getValue());
        $this->assertSame('Kamis, 12 November 2026', $sheet->getCell('B20')->getValue());
        $this->assertSame('75 menit', $sheet->getCell('D20')->getValue());
        $this->assertSame('Administrasi kegiatan', $sheet->getCell('F20')->getValue());
        $this->assertSame('Mencatat dan mengarsipkan kegiatan.', $sheet->getCell('H20')->getValue());
        $this->assertSame('Menunggu persetujuan', $sheet->getCell('J20')->getValue());
        $this->assertSame('https://example.com/laporan', $sheet->getCell('L20')->getHyperlink()->getUrl());
        $this->assertSame('Catatan & tindak Lanjut', $sheet->getCell('A40')->getValue());

        $february = app(LaporanHarianTuExport::class)->buildSpreadsheet($user, 2, 2026)->getSheetByName('Identitas Laporan');
        $this->assertSame(28, $february->getCell('A36')->getValue());
        $this->assertSame('Catatan & tindak Lanjut', $february->getCell('A38')->getValue());

        $january = app(LaporanHarianTuExport::class)->buildSpreadsheet($user, 1, 2026)->getSheetByName('Identitas Laporan');
        $this->assertSame(31, $january->getCell('A39')->getValue());
        $this->assertSame('Catatan & tindak Lanjut', $january->getCell('A41')->getValue());
        $this->assertContains('B39:C39', $january->getMergeCells());

        $response = $this->actingAs($user, 'sanctum')
            ->get('/api/v1/laporan/harian/export?bulan=11&tahun=2026')
            ->assertOk()
            ->assertDownload('laporan-harian-tu-2026-11.xlsx');
        $temporaryFile = tempnam(sys_get_temp_dir(), 'laporan-tu-');
        file_put_contents($temporaryFile, $response->streamedContent());
        $downloaded = IOFactory::load($temporaryFile);
        $this->assertSame('Kamis, 12 November 2026', $downloaded->getSheetByName('Identitas Laporan')->getCell('B20')->getValue());
        unlink($temporaryFile);
    }
}
