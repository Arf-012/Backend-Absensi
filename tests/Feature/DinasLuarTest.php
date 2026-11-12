<?php

namespace Tests\Feature;

use App\Exports\AbsensiExport;
use App\Exports\AbsensiPerRoleSheet;
use App\Models\Absensi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DinasLuarTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-11-11';
    private const LOCATION = ['latitude' => -6.467017, 'longitude' => 106.864356];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Carbon::setTestNow(self::DATE . ' 00:10:11');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createUser(string $role = 'guru'): User
    {
        return User::factory()->create([
            'user_id' => uniqid('user_'),
            'role' => $role,
            'no_induk' => fake()->unique()->numerify('##########'),
        ]);
    }

    private function payload(string $action): array
    {
        // A real 1x1 PNG supports image validation without GD.
        $photo = UploadedFile::fake()->createWithContent('dinas-luar.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='
        ));

        return [
            'photo_' . $action => $photo,
            'keterangan' => 'Keterangan dinas ' . $action,
            'ttd' => 'tanda-tangan-' . $action,
        ];
    }

    private function endpoint(string $version, string $action): string
    {
        return "/api/{$version}/absen/dinas-luar/{$action}";
    }

    private function attendance(User $user, array $attributes = []): Absensi
    {
        return Absensi::create(array_merge([
            'user_id' => $user->user_id,
            'tgl_masuk' => self::DATE,
            'jam_masuk' => '00:00:01',
            'keterangan_masuk' => 'dinas luar',
            'photo_masuk' => 'absensi/masuk.png',
            'keterangan' => 'Catatan masuk asli',
            'ttd' => 'ttd-masuk-asli',
            'predikat' => null,
        ], $attributes))->fresh();
    }

    public static function versions(): iterable
    {
        yield 'v1' => ['v1'];
        yield 'v2' => ['v2'];
    }

    public static function roles(): iterable
    {
        foreach (self::versions() as [$version]) {
            foreach (['guru', 'tata-usaha', 'ob', 'satpam'] as $role) {
                yield "{$version} {$role}" => [$version, $role];
            }
        }
    }

    public static function endpoints(): iterable
    {
        foreach (self::versions() as [$version]) {
            foreach (['masuk', 'pulang'] as $action) {
                yield "{$version} {$action}" => [$version, $action];
            }
        }
    }

    public static function categories(): iterable
    {
        foreach (self::versions() as [$version]) {
            foreach (['hadir', 'izin', 'sakit', 'cuti', 'tidak hadir', 'dinas luar'] as $category) {
                yield "{$version} {$category}" => [$version, $category];
            }
        }
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function endpoints_require_sanctum_authentication(string $version, string $action): void
    {
        $this->postJson($this->endpoint($version, $action), $this->payload($action))->assertUnauthorized();
        $this->assertDatabaseCount('absensis', 0);
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function each_input_is_required(string $version, string $action): void
    {
        $user = $this->createUser();
        $record = $action === 'pulang' ? $this->attendance($user) : null;
        $original = $record?->getAttributes();
        $this->actingAs($user, 'sanctum');

        foreach (['photo_' . $action, 'keterangan', 'ttd'] as $field) {
            $payload = $this->payload($action);
            unset($payload[$field]);
            $this->postJson($this->endpoint($version, $action), $payload)
                ->assertUnprocessable()->assertJsonValidationErrors([$field]);
        }

        $this->assertDatabaseCount('absensis', $record ? 1 : 0);
        if ($record) {
            $this->assertSame($original, $record->fresh()->getAttributes());
        }
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[Test]
    #[DataProvider('roles')]
    public function employees_can_complete_dinas_luar_without_coordinates_or_working_hour_limits(
        string $version,
        string $role
    ): void {
        $user = $this->createUser($role);
        $entry = $this->payload('masuk');
        $this->actingAs($user, 'sanctum')
            ->postJson($this->endpoint($version, 'masuk'), $entry)
            ->assertOk()->assertJsonStructure(['message', 'data' => ['id', 'photo_masuk']]);

        $record = Absensi::where('user_id', $user->user_id)->sole();
        $this->assertDatabaseHas('absensis', [
            'id' => $record->id, 'tgl_masuk' => self::DATE, 'jam_masuk' => '00:10:11',
            'keterangan_masuk' => 'dinas luar', 'predikat' => null,
            'keterangan' => $entry['keterangan'], 'ttd' => $entry['ttd'], 'jam_pulang' => null,
        ]);
        Storage::disk('public')->assertExists($record->photo_masuk);
        $this->getJson("/api/v1/absen/cek-masuk/{$user->user_id}")
            ->assertOk()->assertJsonPath('status', true);
        $this->getJson("/api/v1/absen/cek-pulang/{$user->user_id}")->assertUnauthorized();

        Carbon::setTestNow(self::DATE . ' 00:20:22');
        $exit = $this->payload('pulang');
        $this->postJson($this->endpoint($version, 'pulang'), $exit)
            ->assertOk()->assertJsonStructure(['message', 'data' => ['id', 'photo_keluar']])
            ->assertJsonPath('data.id', $record->id);
        $record->refresh();
        $this->assertDatabaseHas('absensis', [
            'id' => $record->id, 'tgl_pulang' => self::DATE, 'jam_pulang' => '00:20:22',
            'keterangan_pulang' => 'dinas luar', 'catatan_pulang' => $exit['keterangan'],
            'ttd_pulang' => $exit['ttd'], 'keterangan' => $entry['keterangan'], 'ttd' => $entry['ttd'],
        ]);
        Storage::disk('public')->assertExists($record->photo_keluar);
        $this->getJson("/api/v1/absen/cek-pulang/{$user->user_id}")
            ->assertOk()->assertJsonPath('status', true);
        $this->getJson("/api/v1/absen/see/{$user->user_id}")
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $record->id)
            ->assertJsonPath('0.keterangan_masuk', 'dinas luar')
            ->assertJsonPath('0.label_status', 'Dinas Luar (DL)')
            ->assertJsonPath('0.keterangan_pulang', 'dinas luar')
            ->assertJsonPath('0.keterangan', $entry['keterangan'])->assertJsonPath('0.ttd', $entry['ttd'])
            ->assertJsonPath('0.catatan_pulang', $exit['keterangan'])->assertJsonPath('0.ttd_pulang', $exit['ttd']);

        $original = $record->getAttributes();
        $files = Storage::disk('public')->allFiles();
        $this->postJson($this->endpoint($version, 'pulang'), $this->payload('pulang'))->assertForbidden();
        $this->postJson($this->endpoint($version, 'masuk'), $this->payload('masuk'))->assertForbidden();
        $this->assertSame($original, $record->fresh()->getAttributes());
        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('absensis', 1);
    }

    #[Test]
    #[DataProvider('categories')]
    public function any_same_day_attendance_blocks_dinas_luar_check_in(string $version, string $category): void
    {
        $user = $this->createUser();
        $record = $this->attendance($user, ['keterangan_masuk' => $category]);
        $original = $record->getAttributes();

        $this->actingAs($user, 'sanctum')
            ->postJson($this->endpoint($version, 'masuk'), $this->payload('masuk'))->assertForbidden();

        $this->assertSame($original, $record->fresh()->getAttributes());
        $this->assertDatabaseCount('absensis', 1);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[Test]
    #[DataProvider('roles')]
    public function checkout_requires_an_owned_same_day_dinas_luar_session_even_for_satpam(
        string $version,
        string $role
    ): void {
        $user = $this->createUser($role);
        $other = $this->createUser($role);
        $this->actingAs($user, 'sanctum');
        $url = $this->endpoint($version, 'pulang');
        $this->postJson($url, $this->payload('pulang'))->assertForbidden();

        $otherRecord = $this->attendance($other);
        $otherOriginal = $otherRecord->getAttributes();
        $this->postJson($url, array_merge($this->payload('pulang'), ['user_id' => $other->user_id]))
            ->assertForbidden();
        $yesterday = $this->attendance($user, ['tgl_masuk' => '2026-11-10', 'shift' => 'malam']);
        $yesterdayOriginal = $yesterday->getAttributes();
        $this->postJson($url, $this->payload('pulang'))->assertForbidden();
        $today = $this->attendance($user, ['keterangan_masuk' => 'hadir']);
        $todayOriginal = $today->getAttributes();
        $this->postJson($url, $this->payload('pulang'))->assertForbidden();

        $this->assertSame($otherOriginal, $otherRecord->fresh()->getAttributes());
        $this->assertSame($yesterdayOriginal, $yesterday->fresh()->getAttributes());
        $this->assertSame($todayOriginal, $today->fresh()->getAttributes());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[Test]
    #[DataProvider('roles')]
    public function dinas_luar_blocks_ordinary_attendance_and_permission(string $version, string $role): void
    {
        $user = $this->createUser($role);
        $record = $this->attendance($user);
        $original = $record->getAttributes();
        Carbon::setTestNow(self::DATE . ' 20:00:00');
        $this->actingAs($user, 'sanctum');

        foreach (['masuk', 'pulang'] as $action) {
            $this->postJson("/api/{$version}/absen/{$action}", $this->payload($action) + self::LOCATION)
                ->assertForbidden();
        }
        $payload = $this->payload('masuk');
        $payload['photo_izin'] = $payload['photo_masuk'];
        unset($payload['photo_masuk']);
        // The existing izin endpoint returns 400 for conflicting attendance.
        $this->postJson('/api/v1/absen/izin', $payload)->assertStatus(400);

        $this->assertSame($original, $record->fresh()->getAttributes());
        $this->assertDatabaseCount('absensis', 1);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    #[Test]
    #[DataProvider('versions')]
    public function ordinary_attendance_keeps_location_rules_and_normal_classification(string $version): void
    {
        $user = $this->createUser();
        $this->actingAs($user, 'sanctum');
        Carbon::setTestNow(self::DATE . ' 07:00:00');
        $this->postJson("/api/{$version}/absen/masuk", $this->payload('masuk'))
            ->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude']);
        $this->postJson("/api/{$version}/absen/masuk", $this->payload('masuk') + [
            'latitude' => -7.0, 'longitude' => 110.0,
        ])->assertForbidden();
        $this->postJson("/api/{$version}/absen/masuk", $this->payload('masuk') + self::LOCATION)->assertOk();
        Carbon::setTestNow(self::DATE . ' 14:00:00');
        $this->postJson("/api/{$version}/absen/pulang", $this->payload('pulang') + self::LOCATION)->assertOk();

        $this->assertDatabaseHas('absensis', [
            'user_id' => $user->user_id, 'keterangan_masuk' => 'hadir',
            'keterangan_pulang' => 'normal', 'predikat' => 'Tepat Waktu',
        ]);
        $this->assertDatabaseCount('absensis', 1);
    }

    #[Test]
    public function unfinished_yesterdays_dinas_luar_does_not_block_satpam_checkout_status_today(): void
    {
        $user = $this->createUser('satpam');
        $this->attendance($user, ['tgl_masuk' => '2026-11-10']);
        $this->attendance($user, [
            'keterangan_masuk' => 'hadir', 'jam_pulang' => '00:10:00',
            'tgl_pulang' => self::DATE, 'keterangan_pulang' => 'normal',
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/absen/cek-pulang/{$user->user_id}")
            ->assertOk()->assertJsonPath('status', true);
    }

    #[Test]
    public function recap_counts_hadir_and_dinas_luar_only_for_the_requested_user_and_month(): void
    {
        $user = $this->createUser();
        $this->attendance($user);
        $this->attendance($user, [
            'tgl_masuk' => '2026-11-10', 'jam_pulang' => '15:00:00',
            'tgl_pulang' => '2026-11-10', 'keterangan_pulang' => 'dinas luar',
        ]);
        $this->attendance($user, ['tgl_masuk' => '2026-11-09', 'keterangan_masuk' => 'hadir']);
        $this->attendance($user, ['tgl_masuk' => '2026-11-08', 'keterangan_masuk' => 'izin']);
        $this->attendance($user, ['tgl_masuk' => '2026-10-31']);
        $this->attendance($user, ['tgl_masuk' => '2025-11-11']);
        $this->attendance($this->createUser());

        $response = $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/absen/recap/{$user->user_id}?bulan=11&tahun=2026")->assertOk();

        // SQL SUM can be serialized as a numeric string depending on the driver.
        $this->assertEquals(3, $response->json('rekap.total_hadir'));
        $this->assertEquals(1, $response->json('rekap.total_izin'));
        $this->assertNotContains(self::DATE, $response->json('rekap.tanggal_tidak_absen'));
    }

    #[Test]
    public function both_exports_label_dinas_luar_without_changing_ordinary_labels(): void
    {
        $user = $this->createUser();
        $this->attendance($user, [
            'jam_pulang' => '15:00:00', 'tgl_pulang' => self::DATE, 'keterangan_pulang' => 'dinas luar',
        ]);
        $this->attendance($user, ['tgl_masuk' => '2026-11-10']);
        $this->attendance($user, [
            'tgl_masuk' => '2026-11-09', 'keterangan_masuk' => 'hadir', 'keterangan_pulang' => 'normal',
        ]);
        $this->attendance($user, ['tgl_masuk' => '2026-10-31']);
        $this->attendance($this->createUser('ob'));

        foreach ([new AbsensiExport('2026-11-01', '2026-11-30'),
            new AbsensiPerRoleSheet('guru', '2026-11-01', '2026-11-30')] as $export) {
            $rows = $export->collection();
            $this->assertCount($export instanceof AbsensiPerRoleSheet ? 3 : 4, $rows);
            $rows = $rows->where('Nama User', $user->name)->keyBy('Tanggal');
            $this->assertSame('Dinas Luar (DL)', $rows[self::DATE]['Keterangan Masuk']);
            $this->assertSame('Dinas Luar (DL)', $rows[self::DATE]['Keterangan Pulang']);
            $this->assertSame('Dinas Luar (DL)', $rows['2026-11-10']['Keterangan Masuk']);
            $this->assertNull($rows['2026-11-10']['Keterangan Pulang']);
            $this->assertSame('hadir', $rows['2026-11-09']['Keterangan Masuk']);
            $this->assertSame('normal', $rows['2026-11-09']['Keterangan Pulang']);
        }
    }
}
