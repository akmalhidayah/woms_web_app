<?php

namespace Tests\Unit\AppSheet;

use App\Exceptions\AppSheet\GoogleOAuthException;
use App\Services\AppSheet\GoogleOAuthService;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class GoogleOAuthServiceTest extends TestCase
{
    private const LEGACY_SHEETS_READ_ONLY_SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';

    private const TOKEN_PATH = 'appsheet/google/oauth-tokens.enc';

    /**
     * @var list<string>
     */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.stores.file' => ['driver' => 'array'],
            'services.google.service_account_json_path' => null,
            'services.google.client_id' => 'google-client-id',
            'services.google.client_secret' => 'google-client-secret',
            'services.google.redirect_uri' => 'https://woms.test/admin/appsheet/google/callback',
        ]);

        Cache::flush();
        Storage::fake('local');
        Http::preventStrayRequests();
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

    public function test_authorization_url_requests_sheets_write_and_drive_read_only_scopes(): void
    {
        $query = parse_url((new GoogleOAuthService)->authorizationUrl('oauth-state'), PHP_URL_QUERY);
        parse_str(is_string($query) ? $query : '', $parameters);

        self::assertSame(implode(' ', GoogleOAuthService::SCOPES), $parameters['scope']);
        self::assertSame([
            GoogleOAuthService::SHEETS_SCOPE,
            GoogleOAuthService::DRIVE_SCOPE,
        ], preg_split('/\s+/', $parameters['scope'], -1, PREG_SPLIT_NO_EMPTY));
        self::assertSame('https://woms.test/admin/appsheet/google/callback', $parameters['redirect_uri']);
        self::assertSame('https://www.googleapis.com/auth/spreadsheets', GoogleOAuthService::SHEETS_SCOPE);
        self::assertSame('https://www.googleapis.com/auth/drive.readonly', GoogleOAuthService::DRIVE_SCOPE);
    }

    public function test_authorization_code_response_with_both_scopes_is_accepted_and_stored_encrypted(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response($this->tokenResponse(
                GoogleOAuthService::DRIVE_SCOPE."\n".GoogleOAuthService::SHEETS_SCOPE,
            )),
        ]);

        $google = new GoogleOAuthService;
        $google->exchangeCode('authorization-code');

        $encrypted = Storage::disk('local')->get(self::TOKEN_PATH);
        self::assertStringNotContainsString('new-access-token', $encrypted);
        self::assertStringNotContainsString('new-refresh-token', $encrypted);

        $tokens = $this->storedTokens();
        self::assertSame('new-access-token', $tokens['access_token']);
        self::assertSame('new-refresh-token', $tokens['refresh_token']);
        self::assertSame(implode(' ', GoogleOAuthService::SCOPES), $tokens['scope']);
        self::assertTrue($google->hasDriveReadScope());
        self::assertTrue($google->hasSheetsWriteScope());
    }

    public function test_authorization_code_response_without_drive_scope_is_rejected(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response($this->tokenResponse(GoogleOAuthService::SHEETS_SCOPE)),
        ]);

        $this->expectException(GoogleOAuthException::class);
        $this->expectExceptionMessage('Izin membaca Google Drive belum diberikan. Silakan hubungkan Google kembali dan berikan izin tersebut.');

        (new GoogleOAuthService)->exchangeCode('authorization-code');
    }

    public function test_authorization_code_response_without_sheets_scope_is_rejected(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response($this->tokenResponse(GoogleOAuthService::DRIVE_SCOPE)),
        ]);

        $this->expectException(GoogleOAuthException::class);
        $this->expectExceptionMessage('Izin Google Sheets belum diberikan. Silakan hubungkan Google kembali dan berikan izin tersebut.');

        (new GoogleOAuthService)->exchangeCode('authorization-code');
    }

    public function test_oauth_failure_does_not_expose_secrets_in_exception_or_log(): void
    {
        Log::spy();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'error' => 'server_error',
                'error_description' => 'sensitive-access-token sensitive-refresh-token sensitive-response-body',
            ], 500),
        ]);

        try {
            (new GoogleOAuthService)->exchangeCode('sensitive-authorization-code');
            self::fail('Expected a safe OAuth exception.');
        } catch (GoogleOAuthException $exception) {
            self::assertStringNotContainsString('sensitive-authorization-code', $exception->getMessage());
            self::assertStringNotContainsString('sensitive-access-token', $exception->getMessage());
            self::assertStringNotContainsString('sensitive-refresh-token', $exception->getMessage());
            self::assertStringNotContainsString('sensitive-response-body', $exception->getMessage());
        }

        Log::shouldNotHaveReceived('warning');
    }

    public function test_refresh_preserves_refresh_token_and_granted_scopes_when_google_omits_scope(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push($this->tokenResponse(implode(' ', GoogleOAuthService::SCOPES), 120))
                ->push([
                    'access_token' => 'refreshed-access-token',
                    'expires_in' => 3600,
                    'token_type' => 'Bearer',
                ]),
        ]);

        $google = new GoogleOAuthService;
        $google->exchangeCode('authorization-code');
        $this->travel(61)->seconds();

        self::assertSame('refreshed-access-token', $google->accessToken());

        $tokens = $this->storedTokens();
        self::assertSame('new-refresh-token', $tokens['refresh_token']);
        self::assertSame(implode(' ', GoogleOAuthService::SCOPES), $tokens['scope']);
        Http::assertSentCount(2);
    }

    public function test_unexpired_legacy_sheets_only_token_remains_readable_until_reconnect(): void
    {
        $this->storeLegacyTokens([
            'access_token' => 'legacy-access-token',
            'refresh_token' => 'legacy-refresh-token',
            'expires_in' => 3600,
            'expires_at' => now()->addHour()->timestamp,
            'scope' => self::LEGACY_SHEETS_READ_ONLY_SCOPE,
            'client_id_hash' => hash('sha256', 'google-client-id'),
        ]);

        $google = new GoogleOAuthService;

        self::assertTrue($google->isConnected());
        self::assertFalse($google->hasDriveReadScope());
        self::assertFalse($google->hasSheetsWriteScope());
        self::assertSame('legacy-access-token', $google->accessToken());
        Http::assertNothingSent();
    }

    public function test_expired_legacy_read_scope_can_refresh_but_still_cannot_write(): void
    {
        $this->storeLegacyTokens([
            'access_token' => 'expired-legacy-access-token',
            'refresh_token' => 'legacy-refresh-token',
            'expires_in' => 3600,
            'expires_at' => now()->subMinute()->timestamp,
            'scope' => self::LEGACY_SHEETS_READ_ONLY_SCOPE,
            'client_id_hash' => hash('sha256', 'google-client-id'),
        ]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'refreshed-legacy-access-token',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
            ]),
        ]);

        $google = new GoogleOAuthService;

        self::assertSame('refreshed-legacy-access-token', $google->accessToken());
        self::assertFalse($google->hasSheetsWriteScope());
        self::assertSame(self::LEGACY_SHEETS_READ_ONLY_SCOPE, $this->storedTokens()['scope']);
        Http::assertSentCount(1);
    }

    public function test_service_account_exchanges_rs256_jwt_for_access_token_and_caches_token(): void
    {
        [$privateKeyPem, $publicKeyPem] = $this->generateEphemeralRsaKeyPair();
        $clientEmail = 'woms-sheets@woms-project.iam.gserviceaccount.com';
        $tokenUri = 'https://oauth2.googleapis.com/token';
        $jsonPath = $this->createTempServiceAccountFile([
            'client_email' => $clientEmail,
            'private_key' => $privateKeyPem,
            'token_uri' => $tokenUri,
        ]);

        config(['services.google.service_account_json_path' => $jsonPath]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push([
                    'access_token' => 'sa-access-token-1',
                    'expires_in' => 3600,
                    'token_type' => 'Bearer',
                ])
                ->push([
                    'access_token' => 'sa-access-token-2',
                    'expires_in' => 3600,
                    'token_type' => 'Bearer',
                ]),
        ]);

        $google = new GoogleOAuthService;

        self::assertTrue($google->usesServiceAccount());
        self::assertTrue($google->isConnected());
        self::assertTrue($google->hasDriveReadScope());
        self::assertTrue($google->hasSheetsWriteScope());

        self::assertSame('sa-access-token-1', $google->accessToken());
        self::assertSame('sa-access-token-1', (new GoogleOAuthService)->accessToken());

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $request) use ($clientEmail, $tokenUri, $publicKeyPem): bool {
            if ($request->url() !== $tokenUri) {
                return false;
            }

            if ($request['grant_type'] !== 'urn:ietf:params:oauth:grant-type:jwt-bearer') {
                return false;
            }

            $assertion = $request['assertion'] ?? '';
            if (! is_string($assertion)) {
                return false;
            }

            $segments = explode('.', $assertion);
            if (count($segments) !== 3) {
                return false;
            }

            [$encodedHeader, $encodedPayload, $encodedSignature] = $segments;
            $header = json_decode($this->base64UrlDecode($encodedHeader), true, 512, JSON_THROW_ON_ERROR);
            $claims = json_decode($this->base64UrlDecode($encodedPayload), true, 512, JSON_THROW_ON_ERROR);
            $signature = $this->base64UrlDecode($encodedSignature);

            self::assertSame(['alg' => 'RS256', 'typ' => 'JWT'], $header);
            self::assertSame($clientEmail, $claims['iss']);
            self::assertSame(implode(' ', GoogleOAuthService::SCOPES), $claims['scope']);
            self::assertSame($tokenUri, $claims['aud']);
            self::assertSame(3600, $claims['exp'] - $claims['iat']);
            self::assertSame(
                1,
                openssl_verify($encodedHeader.'.'.$encodedPayload, $signature, $publicKeyPem, OPENSSL_ALGO_SHA256),
            );

            return true;
        });

        $this->travel(51)->minutes();
        self::assertSame('sa-access-token-2', $google->accessToken());
        Http::assertSentCount(2);
    }

    public function test_service_account_supports_relative_path_from_storage_path(): void
    {
        [$privateKeyPem] = $this->generateEphemeralRsaKeyPair();
        $relativePath = 'app/private/appsheet/google/test-service-account-'.Str::uuid().'.json';
        $fullPath = storage_path($relativePath);
        $directory = dirname($fullPath);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($fullPath, json_encode([
            'client_email' => 'relative@woms-project.iam.gserviceaccount.com',
            'private_key' => $privateKeyPem,
        ], JSON_THROW_ON_ERROR));
        $this->tempFiles[] = $fullPath;

        config(['services.google.service_account_json_path' => $relativePath]);

        $google = new GoogleOAuthService;

        self::assertTrue($google->usesServiceAccount());
        self::assertTrue($google->isConnected());
        self::assertTrue($google->hasDriveReadScope());
        self::assertTrue($google->hasSheetsWriteScope());
    }

    public function test_service_account_with_corrupt_private_key_throws_safe_exception_without_leaking_key(): void
    {
        Log::spy();
        $secretMarker = 'SENSITIVE-BROKEN-PRIVATE-KEY-MARKER';
        $jsonPath = $this->createTempServiceAccountFile([
            'client_email' => 'broken@woms-project.iam.gserviceaccount.com',
            'private_key' => "-----BEGIN PRIVATE KEY-----\n{$secretMarker}\n-----END PRIVATE KEY-----",
        ]);

        config(['services.google.service_account_json_path' => $jsonPath]);

        try {
            (new GoogleOAuthService)->accessToken();
            self::fail('Expected a GoogleOAuthException for invalid private key.');
        } catch (GoogleOAuthException $exception) {
            self::assertStringNotContainsString($secretMarker, $exception->getMessage());
            self::assertStringContainsString('Service Account', $exception->getMessage());
        }

        Http::assertNothingSent();
        Log::shouldNotHaveReceived('warning');
    }

    public function test_empty_or_missing_service_account_path_falls_back_to_legacy_oauth(): void
    {
        config(['services.google.service_account_json_path' => null]);
        $google = new GoogleOAuthService;

        self::assertFalse($google->usesServiceAccount());
        self::assertFalse($google->isConnected());

        config(['services.google.service_account_json_path' => sys_get_temp_dir().'/does-not-exist-'.Str::uuid().'.json']);
        self::assertFalse($google->usesServiceAccount());
        self::assertFalse($google->isConnected());
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function generateEphemeralRsaKeyPair(): array
    {
        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        self::assertNotFalse($resource);

        $privateKeyPem = '';
        self::assertTrue(openssl_pkey_export($resource, $privateKeyPem));

        $details = openssl_pkey_get_details($resource);
        self::assertIsArray($details);

        return [$privateKeyPem, (string) $details['key']];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function createTempServiceAccountFile(array $payload): string
    {
        $path = sys_get_temp_dir().'/woms-sa-'.Str::uuid().'.json';
        file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR));
        $this->tempFiles[] = $path;

        return $path;
    }

    private function base64UrlDecode(string $value): string
    {
        $remainder = strlen($value) % 4;
        if ($remainder > 0) {
            $value .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        self::assertNotFalse($decoded);

        return $decoded;
    }

    /**
     * @return array<string, mixed>
     */
    private function tokenResponse(string $scope, int $expiresIn = 3600): array
    {
        return [
            'access_token' => 'new-access-token',
            'refresh_token' => 'new-refresh-token',
            'expires_in' => $expiresIn,
            'scope' => $scope,
            'token_type' => 'Bearer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function storedTokens(): array
    {
        return json_decode(
            Crypt::decryptString(Storage::disk('local')->get(self::TOKEN_PATH)),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
    }

    /**
     * @param  array<string, mixed>  $tokens
     */
    private function storeLegacyTokens(array $tokens): void
    {
        Storage::disk('local')->put(
            self::TOKEN_PATH,
            Crypt::encryptString(json_encode($tokens, JSON_THROW_ON_ERROR)),
        );
    }
}
