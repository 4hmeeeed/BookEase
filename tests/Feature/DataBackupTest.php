<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\DataBackup;
use App\Models\User;
use App\Services\AttentionService;
use App\Services\DataBackupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/**
 * The hosting keeps no backups, so the owner downloads one .zip from the
 * System page: the database as importable SQL plus every uploaded file.
 */
class DataBackupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->admin()->create(['name' => 'Resort Owner']);
    }

    public function test_the_backup_holds_the_database_and_uploaded_files(): void
    {
        $booking = Booking::factory()->create();
        Storage::disk('local')->put('payment-proofs/test/backup-check.png', 'image-bytes');

        try {
            $path = app(DataBackupService::class)->create($this->owner);

            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path));
            $sql = $zip->getFromName('database.sql');
            $file = $zip->getFromName('files/private/payment-proofs/test/backup-check.png');
            $readme = $zip->getFromName('README.txt');
            $zip->close();
            unlink($path);
        } finally {
            Storage::disk('local')->deleteDirectory('payment-proofs/test');
        }

        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString('INSERT INTO `bookings`', $sql);
        $this->assertStringContainsString($booking->reference_code, $sql);
        $this->assertStringNotContainsString('INSERT INTO `sessions`', $sql);
        $this->assertSame('image-bytes', $file);
        $this->assertStringContainsString('phpMyAdmin', $readme);

        $this->assertSame($this->owner->id, DataBackup::sole()->user_id);
    }

    public function test_the_owner_downloads_it_after_confirming_the_password(): void
    {
        $this->actingAs($this->owner)->post('/admin/system/backup')->assertRedirect(route('password.confirm'));

        $response = $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post('/admin/system/backup');

        $response->assertOk()->assertDownload();
        $this->assertSame(1, DataBackup::count());

        $this->actingAs($this->owner)->get('/admin/system')
            ->assertOk()->assertSee('Download backup')->assertSee('by Resort Owner');
    }

    public function test_staff_and_guests_cannot_download_it(): void
    {
        foreach ([User::factory()->staff()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
                ->post('/admin/system/backup')->assertForbidden();
        }

        $this->assertSame(0, DataBackup::count());
    }

    public function test_the_overview_asks_for_a_backup_once_a_week(): void
    {
        $keys = fn () => array_map(fn ($item) => $item->key, app(AttentionService::class)->items($this->owner));

        $this->assertNotContains('backup', $keys(), 'Nothing to back up yet.');

        Booking::factory()->create();
        $this->assertContains('backup', $keys());

        DataBackup::create(['user_id' => $this->owner->id, 'size_bytes' => 1, 'files_count' => 0]);
        $this->assertNotContains('backup', $keys());

        $this->travel(DataBackup::OVERDUE_DAYS + 1)->days();
        $this->assertContains('backup', $keys());
    }
}
