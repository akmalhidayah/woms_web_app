<?php

namespace App\Services\AppSheet;

use App\Exceptions\AppSheet\GoogleOAuthException;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use SensitiveParameter;
use Throwable;

class GoogleOAuthService
{
    public const SHEETS_SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

    public const DRIVE_SCOPE = 'https://www.googleapis.com/auth/drive.readonly';

    private const LEGACY_SHEETS_READ_ONLY_SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';

    public const SCOPES = [
        self::SHEETS_SCOPE,
        self::DRIVE_SCOPE,
    ];

    private const DEFAULT_TOKEN_URI = 'https://oauth2.googleapis.com/token';

    private const SERVICE_ACCOUNT_GRANT_TYPE = 'urn:ietf:params:oauth:grant-type:jwt-bearer';

    private const SERVICE_ACCOUNT_TOKEN_TTL_MINUTES = 50;

    private const TOKEN_PATH = 'appsheet/google/oauth-tokens.enc';

    /**
     * @var array<string, mixed>|null
     */
    private ?array $cachedTokens = null;

    private bool $tokensLoaded = false;

    private ?string $cachedServiceAccountPath = null;

    /**
     * @var array{client_email: string, private_key: string, token_uri: string}|null
     */
    private ?array $cachedServiceAccountCredentials = null;

    private bool $serviceAccountLoaded = false;

    public function usesServiceAccount(): bool
    {
        return $this->readServiceAccountCredentials() !== null;
    }

    public function authorizationUrl(string $state, bool $canReplaceConnection = false): string
    {
        $this->withTokenLock(fn () => $this->ensureCanReplaceConnection($canReplaceConnection));
        $credentials = $this->credentials();

        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $credentials['client_id'],
            'redirect_uri' => $credentials['redirect_uri'],
            'response_type' => 'code',
            'scope' => $this->requestedScopes(),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(#[SensitiveParameter] string $code, bool $canReplaceConnection = false): void
    {
        $this->withTokenLock(function () use ($code, $canReplaceConnection): void {
            // Periksa kembali di dalam lock: koneksi dapat berubah sejak OAuth dimulai.
            $this->ensureCanReplaceConnection($canReplaceConnection);
            $response = $this->requestTokens([
                ...$this->credentials(),
                'grant_type' => 'authorization_code',
                'code' => $code,
            ]);

            // Koneksi baru dapat berasal dari akun Google lain: gunakan hanya token grant baru.
            $this->storeTokens($this->tokenPayload($response));
        });
    }

    private function ensureCanReplaceConnection(bool $canReplaceConnection): void
    {
        if (! $canReplaceConnection && Storage::disk('local')->exists(self::TOKEN_PATH)) {
            throw new GoogleOAuthException('Hanya Super Admin yang dapat mengganti koneksi Google AppSheet.');
        }
    }

    public function isConnected(): bool
    {
        if ($this->usesServiceAccount()) {
            return true;
        }

        try {
            $tokens = $this->readTokens();

            return $tokens !== null
                && ($tokens['expires_at'] > now()->timestamp || filled($tokens['refresh_token']));
        } catch (GoogleOAuthException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('AppSheet Google OAuth operation failed.', ['exception_type' => $exception::class]);

            throw new GoogleOAuthException('Koneksi Google tidak dapat diproses. Silakan coba kembali atau hubungi pengelola aplikasi.');
        }
    }

    public function hasDriveReadScope(): bool
    {
        if ($this->usesServiceAccount()) {
            return true;
        }

        try {
            $tokens = $this->readTokens();
            $scope = is_string($tokens['scope'] ?? null) ? trim($tokens['scope']) : '';

            return in_array(
                self::DRIVE_SCOPE,
                preg_split('/\s+/', $scope, -1, PREG_SPLIT_NO_EMPTY) ?: [],
                true,
            );
        } catch (GoogleOAuthException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('AppSheet Google OAuth operation failed.', ['exception_type' => $exception::class]);

            throw new GoogleOAuthException('Koneksi Google tidak dapat diproses. Silakan coba kembali atau hubungi pengelola aplikasi.');
        }
    }

    public function hasSheetsWriteScope(): bool
    {
        if ($this->usesServiceAccount()) {
            return true;
        }

        try {
            $tokens = $this->readTokens();
            $scope = is_string($tokens['scope'] ?? null) ? trim($tokens['scope']) : '';

            return in_array(
                self::SHEETS_SCOPE,
                preg_split('/\s+/', $scope, -1, PREG_SPLIT_NO_EMPTY) ?: [],
                true,
            );
        } catch (GoogleOAuthException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Log::warning('AppSheet Google OAuth operation failed.', ['exception_type' => $exception::class]);

            throw new GoogleOAuthException('Koneksi Google tidak dapat diproses. Silakan coba kembali atau hubungi pengelola aplikasi.');
        }
    }

    /**
     * Access token hanya untuk pemakaian server-side oleh service AppSheet.
     */
    public function accessToken(): string
    {
        if ($this->usesServiceAccount()) {
            return $this->serviceAccountAccessToken();
        }

        $cached = $this->tokensLoaded ? $this->cachedTokens : null;
        if (is_array($cached) && $cached['expires_at'] > now()->timestamp + 60) {
            return $cached['access_token'];
        }

        return $this->withTokenLock(function (): string {
            $tokens = $this->readTokens(true);

            if ($tokens === null) {
                throw new GoogleOAuthException('Google belum terhubung. Silakan hubungkan Google terlebih dahulu.');
            }

            if ($tokens['expires_at'] > now()->timestamp + 60) {
                return $tokens['access_token'];
            }

            if (blank($tokens['refresh_token'])) {
                throw new GoogleOAuthException('Koneksi Google perlu diperbarui. Silakan hubungkan Google kembali.');
            }

            $credentials = $this->credentials();

            try {
                $response = $this->requestTokens([
                    'client_id' => $credentials['client_id'],
                    'client_secret' => $credentials['client_secret'],
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $tokens['refresh_token'],
                ]);
            } catch (GoogleOAuthException $exception) {
                if ($exception->requiresReconnect) {
                    $tokens['refresh_token'] = null;
                    $tokens['expires_at'] = 0;
                    $this->storeTokens($tokens);
                }

                throw $exception;
            }

            $storedScope = is_string($tokens['scope'] ?? null) && trim($tokens['scope']) !== ''
                ? $tokens['scope']
                : self::SHEETS_SCOPE;
            $tokens = $this->tokenPayload($response, $tokens['refresh_token'], $storedScope, false);
            $this->storeTokens($tokens);

            return $tokens['access_token'];
        });
    }

    /**
     * @return array<string, string>
     */
    private function credentials(): array
    {
        $credentials = [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => config('services.google.redirect_uri'),
        ];

        foreach ($credentials as $value) {
            if (! is_string($value) || trim($value) === '') {
                throw new GoogleOAuthException('Konfigurasi koneksi Google belum lengkap. Hubungi pengelola aplikasi.');
            }
        }

        return $credentials;
    }

    /**
     * @param  array<string, string>  $payload
     * @return array<string, mixed>
     */
    private function requestTokens(#[SensitiveParameter] array $payload): array
    {
        $response = Http::asForm()
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(20)
            ->withoutRedirecting()
            ->post('https://oauth2.googleapis.com/token', $payload);

        // Jangan memakai throw(): exception HTTP dapat menyertakan isi respons token.
        if (! $response->successful()) {
            if ($response->json('error') === 'invalid_grant') {
                throw new GoogleOAuthException('Otorisasi Google sudah tidak berlaku. Silakan hubungkan Google kembali.', true);
            }

            throw new GoogleOAuthException('Google belum dapat menyelesaikan koneksi. Silakan coba kembali atau hubungi pengelola aplikasi.');
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new GoogleOAuthException('Respons koneksi Google tidak valid. Silakan coba kembali.');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    private function tokenPayload(
        #[SensitiveParameter] array $response,
        #[SensitiveParameter] ?string $refreshToken = null,
        ?string $fallbackScope = null,
        bool $requireAllScopes = true,
    ): array {
        $accessToken = $response['access_token'] ?? null;
        $expiresIn = filter_var($response['expires_in'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $scope = $response['scope'] ?? $fallbackScope;
        $tokenType = $response['token_type'] ?? 'Bearer';

        if (! is_string($accessToken) || trim($accessToken) === '' || $expiresIn === false
            || ! is_string($tokenType) || strtolower($tokenType) !== 'bearer') {
            throw new GoogleOAuthException('Respons koneksi Google tidak valid. Silakan coba kembali.');
        }

        $returnedScopes = is_string($scope)
            ? preg_split('/\s+/', trim($scope), -1, PREG_SPLIT_NO_EMPTY)
            : false;

        $hasRequiredSheetsScope = is_array($returnedScopes)
            && (in_array(self::SHEETS_SCOPE, $returnedScopes, true)
                || (! $requireAllScopes && in_array(self::LEGACY_SHEETS_READ_ONLY_SCOPE, $returnedScopes, true)));

        if (! $hasRequiredSheetsScope) {
            throw new GoogleOAuthException('Izin Google Sheets belum diberikan. Silakan hubungkan Google kembali dan berikan izin tersebut.');
        }

        if ($requireAllScopes && ! in_array(self::DRIVE_SCOPE, $returnedScopes, true)) {
            throw new GoogleOAuthException('Izin membaca Google Drive belum diberikan. Silakan hubungkan Google kembali dan berikan izin tersebut.');
        }

        $returnedRefreshToken = $response['refresh_token'] ?? null;
        if (is_string($returnedRefreshToken) && trim($returnedRefreshToken) !== '') {
            $refreshToken = $returnedRefreshToken;
        }

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => $expiresIn,
            'expires_at' => now()->timestamp + $expiresIn,
            'scope' => $requireAllScopes ? $this->requestedScopes() : implode(' ', $returnedScopes),
            'client_id_hash' => hash('sha256', $this->credentials()['client_id']),
        ];
    }

    private function requestedScopes(): string
    {
        return implode(' ', self::SCOPES);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readTokens(bool $forceFresh = false): ?array
    {
        if (! $forceFresh && $this->tokensLoaded) {
            return $this->cachedTokens;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists(self::TOKEN_PATH)) {
            $this->tokensLoaded = true;

            return $this->cachedTokens = null;
        }

        $encrypted = $disk->get(self::TOKEN_PATH);
        if (! is_string($encrypted) || $encrypted === '') {
            throw new GoogleOAuthException('Koneksi Google tersimpan tidak dapat dibaca. Silakan hubungkan Google kembali.');
        }

        $tokens = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($tokens) || ! is_string($tokens['access_token'] ?? null)
            || $tokens['access_token'] === '' || ! is_int($tokens['expires_at'] ?? null)
            || ! is_int($tokens['expires_in'] ?? null)
            || (! is_null($tokens['refresh_token'] ?? null) && ! is_string($tokens['refresh_token']))) {
            throw new GoogleOAuthException('Koneksi Google tersimpan tidak valid. Silakan hubungkan Google kembali.');
        }

        if (($tokens['client_id_hash'] ?? null) !== hash('sha256', $this->credentials()['client_id'])) {
            $this->tokensLoaded = true;

            return $this->cachedTokens = null;
        }

        $tokens['refresh_token'] ??= null;
        $this->tokensLoaded = true;

        return $this->cachedTokens = $tokens;
    }

    /**
     * @param  array<string, mixed>  $tokens
     */
    private function storeTokens(#[SensitiveParameter] array $tokens): void
    {
        $encrypted = Crypt::encryptString(json_encode($tokens, JSON_THROW_ON_ERROR));
        $disk = Storage::disk('local');
        $temporaryPath = self::TOKEN_PATH.'.'.Str::uuid().'.tmp';

        try {
            if (! $disk->put($temporaryPath, $encrypted, 'private')
                || ! $disk->move($temporaryPath, self::TOKEN_PATH)) {
                throw new GoogleOAuthException('Koneksi Google gagal disimpan di server. Silakan coba kembali.');
            }
            $this->tokensLoaded = true;
            $this->cachedTokens = $tokens;
        } finally {
            if ($disk->exists($temporaryPath) && ! $disk->delete($temporaryPath)) {
                throw new GoogleOAuthException('Pembersihan file sementara koneksi Google gagal. Hubungi pengelola aplikasi.');
            }
        }
    }

    private function serviceAccountAccessToken(): string
    {
        $credentials = $this->readServiceAccountCredentials();
        if ($credentials === null) {
            throw new GoogleOAuthException('Konfigurasi Google Service Account tidak tersedia atau tidak valid. Periksa file kredensial Service Account.');
        }

        $scope = $this->requestedScopes();
        $keyHash = hash('sha256', $credentials['client_email'].'|'.$scope);
        $cacheKey = 'appsheet:google:service_account:token:'.$keyHash;
        $lockKey = 'appsheet:google:service_account:lock:'.$keyHash;

        $cachedToken = Cache::store()->get($cacheKey);
        if (is_string($cachedToken) && $cachedToken !== '') {
            return $cachedToken;
        }

        try {
            return Cache::store()->lock($lockKey, 60)->block(5, function () use ($cacheKey, $credentials, $scope): string {
                $cachedToken = Cache::store()->get($cacheKey);
                if (is_string($cachedToken) && $cachedToken !== '') {
                    return $cachedToken;
                }

                $assertion = $this->buildServiceAccountJwt($credentials, $scope);
                $response = Http::asForm()
                    ->acceptJson()
                    ->connectTimeout(10)
                    ->timeout(20)
                    ->withoutRedirecting()
                    ->post($credentials['token_uri'], [
                        'grant_type' => self::SERVICE_ACCOUNT_GRANT_TYPE,
                        'assertion' => $assertion,
                    ]);

                // Jangan memakai throw(): exception HTTP dapat menyertakan isi respons token.
                if (! $response->successful()) {
                    throw new GoogleOAuthException('Autentikasi Google Service Account gagal. Periksa file kredensial dan izin akses Spreadsheet/Drive.');
                }

                $data = $response->json();
                $accessToken = is_array($data) ? ($data['access_token'] ?? null) : null;
                $tokenType = is_array($data) ? ($data['token_type'] ?? 'Bearer') : null;

                if (! is_string($accessToken) || trim($accessToken) === ''
                    || ! is_string($tokenType) || strtolower($tokenType) !== 'bearer') {
                    throw new GoogleOAuthException('Respons token Google Service Account tidak valid. Silakan coba kembali.');
                }

                Cache::store()->put($cacheKey, $accessToken, now()->addMinutes(self::SERVICE_ACCOUNT_TOKEN_TTL_MINUTES));

                return $accessToken;
            });
        } catch (GoogleOAuthException $exception) {
            throw $exception;
        } catch (LockTimeoutException) {
            throw new GoogleOAuthException('Koneksi Google sedang diproses. Silakan coba kembali sebentar lagi.');
        } catch (Throwable $exception) {
            Log::warning('AppSheet Google Service Account token exchange failed.', ['exception_type' => $exception::class]);

            throw new GoogleOAuthException('Koneksi Google Service Account tidak dapat diproses. Silakan coba kembali atau hubungi pengelola aplikasi.');
        }
    }

    /**
     * @param  array{client_email: string, private_key: string, token_uri: string}  $credentials
     */
    private function buildServiceAccountJwt(#[SensitiveParameter] array $credentials, string $scope): string
    {
        $now = now()->timestamp;
        $header = $this->base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'typ' => 'JWT',
        ], JSON_THROW_ON_ERROR));
        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => $scope,
            'aud' => $credentials['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $signingInput = $header.'.'.$claims;
        $privateKey = @openssl_pkey_get_private($credentials['private_key']);
        if ($privateKey === false) {
            throw new GoogleOAuthException('Kunci privat Google Service Account tidak valid atau rusak. Periksa file kredensial Service Account.');
        }

        $signature = '';
        $signed = @openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (! $signed || $signature === '') {
            throw new GoogleOAuthException('Gagal menandatangani permintaan token Google Service Account.');
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @return array{client_email: string, private_key: string, token_uri: string}|null
     */
    private function readServiceAccountCredentials(): ?array
    {
        $resolvedPath = $this->resolveServiceAccountPath();

        if ($this->serviceAccountLoaded && $this->cachedServiceAccountPath === $resolvedPath) {
            return $this->cachedServiceAccountCredentials;
        }

        $this->cachedServiceAccountPath = $resolvedPath;
        $this->serviceAccountLoaded = true;
        $this->cachedServiceAccountCredentials = null;

        if ($resolvedPath === null || ! is_file($resolvedPath) || ! is_readable($resolvedPath)) {
            return null;
        }

        $contents = @file_get_contents($resolvedPath);
        if (! is_string($contents) || trim($contents) === '') {
            return null;
        }

        $decoded = json_decode($contents, true);
        if (! is_array($decoded)) {
            return null;
        }

        $clientEmail = is_string($decoded['client_email'] ?? null) ? trim($decoded['client_email']) : '';
        $privateKey = is_string($decoded['private_key'] ?? null) ? trim($decoded['private_key']) : '';
        $tokenUri = is_string($decoded['token_uri'] ?? null) && trim($decoded['token_uri']) !== ''
            ? trim($decoded['token_uri'])
            : self::DEFAULT_TOKEN_URI;

        if ($clientEmail === '' || $privateKey === '') {
            return null;
        }

        return $this->cachedServiceAccountCredentials = [
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => $tokenUri,
        ];
    }

    private function resolveServiceAccountPath(): ?string
    {
        $configured = config('services.google.service_account_json_path');
        if (! is_string($configured)) {
            return null;
        }

        $trimmed = trim($configured);
        if ($trimmed === '') {
            return null;
        }

        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, '\\') || preg_match('/\A[A-Za-z]:[\\\\\/]/', $trimmed) === 1) {
            return $trimmed;
        }

        return storage_path(ltrim($trimmed, '/\\'));
    }

    private function withTokenLock(Closure $callback): mixed
    {
        try {
            return Cache::store()->lock('appsheet:google:tokens', 60)->block(5, $callback);
        } catch (GoogleOAuthException $exception) {
            throw $exception;
        } catch (LockTimeoutException) {
            throw new GoogleOAuthException('Koneksi Google sedang diproses. Silakan coba kembali sebentar lagi.');
        } catch (Throwable $exception) {
            Log::warning('AppSheet Google OAuth operation failed.', ['exception_type' => $exception::class]);

            throw new GoogleOAuthException('Koneksi Google tidak dapat diproses. Silakan coba kembali atau hubungi pengelola aplikasi.');
        }
    }
}
