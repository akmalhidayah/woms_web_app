<?php

namespace Tests\Feature\AppSheet;

use App\Models\User;
use App\Services\AppSheet\AppSheetProfileDirectoryService;
use App\Services\AppSheet\GoogleDriveMediaService;
use App\Services\AppSheet\GoogleSheetsReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class GoogleServiceAccountTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var list<string>
     */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['services.google.service_account_json_path' => null]);
        Cache::flush();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    public function test_appsheet_pages_show_permanent_badge_and_hide_connect_buttons_when_service_account_is_active(): void
    {
        config(['services.google.service_account_json_path' => $this->createEphemeralServiceAccountFile()]);

        $reader = Mockery::mock(GoogleSheetsReader::class);
        $reader->shouldReceive('historyConsumable')->once()->andReturn([]);
        $reader->shouldReceive('stockConsumable')->twice()->andReturn([]);
        $reader->shouldReceive('dailyReports')->once()->andReturn([]);

        $profiles = Mockery::mock(AppSheetProfileDirectoryService::class);
        $media = Mockery::mock(GoogleDriveMediaService::class);

        $this->app->instance(GoogleSheetsReader::class, $reader);
        $this->app->instance(AppSheetProfileDirectoryService::class, $profiles);
        $this->app->instance(GoogleDriveMediaService::class, $media);

        $admin = $this->superAdmin();

        $this->actingAs($admin)
            ->get(route('admin.appsheet.history-consumable.index'))
            ->assertOk()
            ->assertSee('Google Terhubung (Permanen)')
            ->assertDontSee('Hubungkan Ulang')
            ->assertDontSee('Hubungkan Google');

        $this->actingAs($admin)
            ->get(route('admin.appsheet.stock-consumable.index'))
            ->assertOk()
            ->assertSee('Google Terhubung (Permanen)')
            ->assertDontSee('Hubungkan Ulang')
            ->assertDontSee('Hubungkan Google');

        $this->actingAs($admin)
            ->get(route('admin.daily-report.index'))
            ->assertOk()
            ->assertSee('Google Terhubung (Permanen)')
            ->assertDontSee('Hubungkan Ulang')
            ->assertDontSee('Hubungkan Google');
    }

    public function test_oauth_connect_redirects_back_with_info_flash_when_service_account_is_active(): void
    {
        config(['services.google.service_account_json_path' => $this->createEphemeralServiceAccountFile()]);

        $this->actingAs($this->superAdmin())
            ->get(route('admin.appsheet.google.connect', ['return_to' => 'stock']))
            ->assertRedirect(route('admin.appsheet.stock-consumable.index'))
            ->assertSessionHas('appsheet_google_success', 'Koneksi Google sudah menggunakan Service Account permanen dan tidak perlu dihubungkan ulang.')
            ->assertSessionMissing('appsheet_google_error');
    }

    public function test_legacy_oauth_ui_remains_active_when_service_account_is_not_configured(): void
    {
        config(['services.google.service_account_json_path' => null]);

        $this->actingAs($this->superAdmin())
            ->get(route('admin.appsheet.history-consumable.index'))
            ->assertOk()
            ->assertSee('Hubungkan Google')
            ->assertDontSee('Google Terhubung (Permanen)');
    }

    private function createEphemeralServiceAccountFile(): string
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        self::assertNotFalse($resource);

        $privateKeyPem = '';
        self::assertTrue(openssl_pkey_export($resource, $privateKeyPem));

        $path = sys_get_temp_dir().'/woms-feature-sa-'.Str::uuid().'.json';
        file_put_contents($path, json_encode([
            'client_email' => 'woms-feature@woms-project.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ], JSON_THROW_ON_ERROR));
        $this->tempFiles[] = $path;

        return $path;
    }

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'admin_role' => User::ADMIN_ROLE_SUPER_ADMIN,
        ]);
    }
}
