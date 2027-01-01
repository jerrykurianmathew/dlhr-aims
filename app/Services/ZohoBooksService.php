<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Advance;
use App\Models\Client;
use App\Models\EventLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\GstRate;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ZohoBooksService
{
    public const WALKIN_CONTACT_NAME = 'Walk-in Guest';

    private const TOKEN_CACHE_KEY = 'zoho_books_access_token';

    private const ACCOUNTS_SERVER_DC_MAP = [
        'https://accounts.zoho.in' => 'in',
        'https://accounts.zoho.com' => 'com',
        'https://accounts.zoho.eu' => 'eu',
        'https://accounts.zoho.com.au' => 'com.au',
        'https://accounts.zoho.jp' => 'jp',
    ];

    private const LOCATION_DC_MAP = [
        'in' => 'in',
        'us' => 'com',
        'eu' => 'eu',
        'au' => 'com.au',
        'jp' => 'jp',
    ];

    /**
     * Two-digit Indian GST state code to Zoho two-letter state code map.
     */
    private const GST_STATE_CODES = [
        '01' => 'JK', '02' => 'HP', '03' => 'PB', '04' => 'CH', '05' => 'UK',
        '06' => 'HR', '07' => 'DL', '08' => 'RJ', '09' => 'UP', '10' => 'BR',
        '11' => 'SK', '12' => 'AR', '13' => 'NL', '14' => 'MN', '15' => 'MZ',
        '16' => 'TR', '17' => 'ML', '18' => 'AS', '19' => 'WB', '20' => 'JH',
        '21' => 'OD', '22' => 'CG', '23' => 'MP', '24' => 'GJ', '26' => 'DN',
        '27' => 'MH', '29' => 'KA', '30' => 'GA', '31' => 'LD', '32' => 'KL',
        '33' => 'TN', '34' => 'PY', '35' => 'AN', '36' => 'TS', '37' => 'AP',
        '38' => 'LA',
    ];

    public function getCredentials(): array
    {
        $clientId = Setting::get('zoho_client_id') ?: (string) config('services.zoho_books.client_id', '');
        $orgId = Setting::get('zoho_organization_id') ?: (string) config('services.zoho_books.organization_id', '');
        $dc = Setting::get('zoho_dc') ?: (string) config('services.zoho_books.dc', 'in');

        $rawSecret = Setting::get('zoho_client_secret');
        $secretCorrupted = false;
        if ($rawSecret) {
            $decryptedSecret = $this->decryptSecret($rawSecret);
            $clientSecret = $decryptedSecret['value'];
            $secretCorrupted = $decryptedSecret['corrupted'];
        } else {
            $clientSecret = (string) config('services.zoho_books.client_secret', '');
        }

        $rawRefresh = Setting::get('zoho_refresh_token');
        $refreshToken = $rawRefresh
            ? $this->decryptSecret($rawRefresh)['value']
            : (string) config('services.zoho_books.refresh_token', '');

        return [
            'client_id' => trim((string) $clientId),
            'client_secret' => trim((string) $clientSecret),
            'organization_id' => trim((string) $orgId),
            'refresh_token' => trim((string) $refreshToken),
            'dc' => trim((string) $dc) ?: 'in',
            'secret_corrupted' => $secretCorrupted,
        ];
    }

    public function maskValue(string $value): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return '(empty)';
        }

        if (strlen($trimmed) >= 8) {
            return substr($trimmed, 0, 4) . '...' . substr($trimmed, -4);
        }

        return str_repeat('*', strlen($trimmed));
    }

    public function hasClientCredentials(): bool
    {
        $creds = $this->getCredentials();

        return $creds['client_id'] !== ''
            && $creds['client_secret'] !== ''
            && $creds['organization_id'] !== '';
    }

    public function isConfigured(): bool
    {
        $creds = $this->getCredentials();

        return $this->hasClientCredentials() && $creds['refresh_token'] !== '';
    }

    public function isAutoSyncEnabled(): bool
    {
        return $this->isConfigured() && Setting::get('zoho_auto_sync', '1') === '1';
    }

    public function saveCredentials(array $data): void
    {
        Setting::set('zoho_client_id', trim((string) ($data['client_id'] ?? '')));
        Setting::set('zoho_organization_id', trim((string) ($data['organization_id'] ?? '')));
        Setting::set('zoho_dc', trim((string) ($data['dc'] ?? 'in')) ?: 'in');
        Setting::set('zoho_auto_sync', !empty($data['auto_sync']) ? '1' : '0');

        if (!empty($data['client_secret'])) {
            Setting::set('zoho_client_secret', Crypt::encryptString(trim((string) $data['client_secret'])));
        }

        Cache::forget(self::TOKEN_CACHE_KEY);
    }

    public function disconnect(): void
    {
        Setting::set('zoho_refresh_token', '');
        Cache::forget(self::TOKEN_CACHE_KEY);
        EventLog::record('zoho', 'info', 'zoho.oauth.disconnected', 'Disconnected from Zoho Books.');
    }

    public function accountsBaseUrl(): string
    {
        $dc = $this->getCredentials()['dc'];

        return "https://accounts.zoho.{$dc}";
    }

    public function apiBaseUrl(): string
    {
        $dc = $this->getCredentials()['dc'];

        return "https://www.zohoapis.{$dc}/books/v3";
    }

    public function getAuthorizationUrl(string $redirectUri, string $state): string
    {
        $creds = $this->getCredentials();

        return $this->accountsBaseUrl() . '/oauth/v2/auth?' . http_build_query([
            'scope' => 'ZohoBooks.fullaccess.all',
            'client_id' => $creds['client_id'],
            'state' => $state,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'access_type' => 'offline',
            'prompt' => 'consent',
        ]);
    }

    /**
     * Resolve the Zoho Accounts OAuth server URL and matching DC from callback params or saved config.
     *
     * @return array{accounts_url: string, dc: string}
     */
    public function resolveAccountsEndpoint(?string $callbackAccountsServer = null, ?string $callbackLocation = null): array
    {
        $normalizedServer = rtrim(strtolower(trim((string) $callbackAccountsServer)), '/');
        if ($normalizedServer !== '' && isset(self::ACCOUNTS_SERVER_DC_MAP[$normalizedServer])) {
            return [
                'accounts_url' => $normalizedServer,
                'dc' => self::ACCOUNTS_SERVER_DC_MAP[$normalizedServer],
            ];
        }

        $normalizedLocation = strtolower(trim((string) $callbackLocation));
        if ($normalizedLocation !== '' && isset(self::LOCATION_DC_MAP[$normalizedLocation])) {
            $dc = self::LOCATION_DC_MAP[$normalizedLocation];

            return [
                'accounts_url' => "https://accounts.zoho.{$dc}",
                'dc' => $dc,
            ];
        }

        return [
            'accounts_url' => $this->accountsBaseUrl(),
            'dc' => $this->getCredentials()['dc'],
        ];
    }

    public function exchangeGrantCode(
        string $code,
        ?string $redirectUri = null,
        ?string $callbackAccountsServer = null,
        ?string $callbackLocation = null,
    ): void {
        $creds = $this->getCredentials();
        if ($creds['secret_corrupted']) {
            throw new RuntimeException('Stored Zoho Client Secret could not be decrypted. Please re-enter and save your Zoho Client Secret.');
        }

        if ($creds['client_id'] === '' || $creds['client_secret'] === '') {
            throw new RuntimeException('Save Zoho Client ID and Client Secret before connecting.');
        }

        [
            'accounts_url' => $accountsUrl,
            'dc' => $resolvedDc,
        ] = $this->resolveAccountsEndpoint($callbackAccountsServer, $callbackLocation);

        $params = [
            'grant_type' => 'authorization_code',
            'client_id' => $creds['client_id'],
            'client_secret' => $creds['client_secret'],
            'code' => trim($code),
        ];

        if ($redirectUri) {
            $params['redirect_uri'] = $redirectUri;
        }

        $tokenEndpoint = $accountsUrl . '/oauth/v2/token';
        $response = Http::timeout(20)
            ->asForm()
            ->post($tokenEndpoint, $params);

        $json = $response->json() ?? [];
        if (!$response->successful() || (empty($json['refresh_token']) && empty($json['access_token']))) {
            $error = $json['error'] ?? $response->body();
            if (!empty($json['error_description'])) {
                $error .= ' (' . $json['error_description'] . ')';
            }

            $diag = sprintf(
                'endpoint=%s, redirect_uri=%s, client_id=%s (len=%d), secret=%s (len=%d), cb_server=%s, cb_loc=%s',
                $tokenEndpoint,
                $redirectUri ?: '(none)',
                $this->maskValue($creds['client_id']),
                strlen($creds['client_id']),
                $this->maskValue($creds['client_secret']),
                strlen($creds['client_secret']),
                $callbackAccountsServer ?: '(none)',
                $callbackLocation ?: '(none)'
            );

            Log::warning('Zoho OAuth token exchange failed', [
                'error' => $error,
                'status' => $response->status(),
                'endpoint' => $tokenEndpoint,
                'redirect_uri' => $redirectUri ?: '(none)',
                'client_id' => $this->maskValue($creds['client_id']),
                'client_id_len' => strlen($creds['client_id']),
                'secret_preview' => $this->maskValue($creds['client_secret']),
                'secret_len' => strlen($creds['client_secret']),
                'cb_server' => $callbackAccountsServer ?: '(none)',
                'cb_loc' => $callbackLocation ?: '(none)',
            ]);

            EventLog::record(
                'zoho',
                'error',
                'zoho.oauth.failed',
                "Zoho OAuth token exchange failed: {$error}",
                null,
                null,
                null,
                [
                    'endpoint' => $tokenEndpoint,
                    'redirect_uri' => $redirectUri ?: '(none)',
                    'client_id' => $this->maskValue($creds['client_id']),
                    'client_id_len' => strlen($creds['client_id']),
                    'secret_preview' => $this->maskValue($creds['client_secret']),
                    'secret_len' => strlen($creds['client_secret']),
                    'cb_server' => $callbackAccountsServer ?: '(none)',
                    'cb_loc' => $callbackLocation ?: '(none)',
                ]
            );

            throw new RuntimeException("Zoho OAuth token exchange failed: {$error} [{$diag}]");
        }

        if ($resolvedDc !== $creds['dc']) {
            Setting::set('zoho_dc', $resolvedDc);
        }

        if (!empty($json['refresh_token'])) {
            Setting::set('zoho_refresh_token', Crypt::encryptString((string) $json['refresh_token']));
        }

        if (!empty($json['access_token'])) {
            Cache::put(self::TOKEN_CACHE_KEY, (string) $json['access_token'], now()->addMinutes(50));
        }

        EventLog::record(
            'zoho',
            'success',
            'zoho.oauth.connected',
            "Connected to Zoho Books OAuth (DC: .{$resolvedDc}).",
            null,
            null,
            null,
            ['dc' => $resolvedDc, 'organization_id' => $creds['organization_id']]
        );
    }

    public function getAccessToken(): string
    {
        $cached = Cache::get(self::TOKEN_CACHE_KEY);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $creds = $this->getCredentials();
        if (!$this->isConfigured()) {
            throw new RuntimeException('Zoho Books is not connected yet.');
        }

        $response = Http::timeout(20)
            ->asForm()
            ->post($this->accountsBaseUrl() . '/oauth/v2/token', [
                'grant_type' => 'refresh_token',
                'client_id' => $creds['client_id'],
                'client_secret' => $creds['client_secret'],
                'refresh_token' => $creds['refresh_token'],
            ]);

        $json = $response->json() ?? [];
        if (!$response->successful() || empty($json['access_token'])) {
            $error = $json['error'] ?? $response->body();
            throw new RuntimeException('Failed to refresh Zoho Books access token: ' . $error);
        }

        $token = (string) $json['access_token'];
        Cache::put(self::TOKEN_CACHE_KEY, $token, now()->addMinutes(50));

        return $token;
    }

    public function request(string $method, string $path, array $query = [], array $body = [], bool $retryOnUnauthorized = true): array
    {
        $creds = $this->getCredentials();
        if ($creds['organization_id'] === '') {
            throw new RuntimeException('Zoho Books Organization ID is missing.');
        }

        $token = $this->getAccessToken();
        $queryParams = array_merge(['organization_id' => $creds['organization_id']], $query);
        $url = rtrim($this->apiBaseUrl(), '/') . '/' . ltrim($path, '/') . '?' . http_build_query($queryParams);

        $pending = Http::timeout(20)->withHeaders([
            'Authorization' => 'Zoho-oauthtoken ' . $token,
        ]);

        $upperMethod = strtoupper($method);
        $response = match ($upperMethod) {
            'GET' => $pending->get($url),
            'POST' => $body === [] ? $pending->post($url) : $pending->asJson()->post($url, $body),
            'PUT' => $pending->asJson()->put($url, $body),
            'DELETE' => $pending->delete($url),
            default => throw new RuntimeException("Unsupported HTTP method: {$method}"),
        };

        if ($response->status() === 401 && $retryOnUnauthorized) {
            Cache::forget(self::TOKEN_CACHE_KEY);

            return $this->request($method, $path, $query, $body, false);
        }

        $json = $response->json();
        if (!$response->successful() || (is_array($json) && isset($json['code']) && (int) $json['code'] !== 0)) {
            $message = is_array($json) && !empty($json['message'])
                ? (string) $json['message']
                : ('HTTP ' . $response->status() . ': ' . Str::limit($response->body(), 300));

            throw new RuntimeException($message);
        }

        return is_array($json) ? $json : [];
    }

    public function getCachedAccounts(): array
    {
        return $this->getCachedJsonArray('zoho_cached_accounts');
    }

    public function getCachedExpenseAccounts(): array
    {
        return $this->getCachedJsonArray('zoho_cached_expense_accounts');
    }

    public function getCachedTaxes(): array
    {
        return $this->getCachedJsonArray('zoho_cached_taxes');
    }

    private function getCachedJsonArray(string $key): array
    {
        $raw = Setting::get($key);
        $decoded = $raw ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Fetch active Cash/Bank, Expense/Equity accounts, and GST taxes/tax groups from Zoho Books and auto-map unmapped AIMS masters.
     */
    public function fetchAndAutoMapMetadata(): array
    {
        $accounts = [];
        $expenseAccounts = [];
        $expenseAccountTypes = [
            'expense',
            'other_expense',
            'cost_of_goods_sold',
            'equity',
            'other_current_liability',
            'fixed_asset',
            'other_current_asset',
        ];
        $page = 1;
        do {
            $resp = $this->request('GET', 'chartofaccounts', ['page' => $page, 'per_page' => 200]);
            foreach ($resp['chartofaccounts'] ?? [] as $acct) {
                $type = strtolower((string) ($acct['account_type'] ?? ''));
                $isActive = (bool) ($acct['is_active'] ?? true);
                if (!$isActive) {
                    continue;
                }

                $entry = [
                    'account_id' => (string) $acct['account_id'],
                    'account_name' => (string) $acct['account_name'],
                    'account_type' => $type,
                ];

                if (in_array($type, ['cash', 'bank'], true)) {
                    $accounts[] = $entry;
                } elseif (in_array($type, $expenseAccountTypes, true)) {
                    $expenseAccounts[] = $entry;
                }
            }
            $hasMore = (bool) ($resp['page_context']['has_more_page'] ?? false);
            $page++;
        } while ($hasMore && $page <= 5);

        $taxes = [];
        $seenTaxIds = [];
        $taxesResp = $this->request('GET', 'settings/taxes');
        foreach ($taxesResp['taxes'] ?? [] as $tax) {
            $taxId = (string) ($tax['tax_id'] ?? '');
            if ($taxId === '' || isset($seenTaxIds[$taxId])) {
                continue;
            }
            $seenTaxIds[$taxId] = true;
            $taxes[] = [
                'tax_id' => $taxId,
                'tax_name' => (string) ($tax['tax_name'] ?? 'Tax'),
                'tax_percentage' => (float) ($tax['tax_percentage'] ?? 0),
                'tax_type' => (string) ($tax['tax_type'] ?? ''),
            ];
        }

        Setting::set('zoho_cached_accounts', json_encode($accounts));
        Setting::set('zoho_cached_expense_accounts', json_encode($expenseAccounts));
        Setting::set('zoho_cached_taxes', json_encode($taxes));

        $this->autoMapAccounts($accounts);
        $this->autoMapExpenseCategories($expenseAccounts);
        $this->autoMapGstRates($taxes);

        EventLog::record(
            'zoho',
            'success',
            'zoho.metadata.fetched',
            sprintf(
                'Fetched %d cash/bank accounts, %d expense/equity accounts, and %d tax rules from Zoho Books.',
                count($accounts),
                count($expenseAccounts),
                count($taxes)
            ),
            null,
            null,
            null,
            [
                'accounts_count' => count($accounts),
                'expense_accounts_count' => count($expenseAccounts),
                'taxes_count' => count($taxes),
            ]
        );

        return [
            'accounts' => $accounts,
            'expense_accounts' => $expenseAccounts,
            'taxes' => $taxes,
        ];
    }

    public function autoMapExpenseCategories(array $zohoExpenseAccounts): void
    {
        if ($zohoExpenseAccounts === []) {
            return;
        }

        $equityAccounts = array_values(array_filter(
            $zohoExpenseAccounts,
            fn (array $acct): bool => ($acct['account_type'] ?? '') === 'equity'
        ));
        $operationalAccounts = array_values(array_filter(
            $zohoExpenseAccounts,
            fn (array $acct): bool => in_array($acct['account_type'] ?? '', ['expense', 'other_expense', 'cost_of_goods_sold'], true)
        ));

        foreach (ExpenseCategory::all() as $category) {
            if (!empty($category->zoho_account_id)) {
                continue;
            }

            $matched = null;
            if (!$category->is_operational) {
                foreach (["Owner's Drawings", 'Owner Drawings', 'Drawings', 'Draw'] as $needle) {
                    $matched = $this->findZohoAccountByName($equityAccounts, $needle);
                    if ($matched) {
                        break;
                    }
                }
            } else {
                $matched = $this->findZohoAccountByName($operationalAccounts, (string) $category->name);
                if (!$matched) {
                    $name = mb_strtolower((string) $category->name);
                    $aliases = [];
                    if (preg_match('/electric|power|\beb\b/', $name) === 1) {
                        $aliases = ['Utilities', 'Electricity'];
                    } elseif (preg_match('/maint|repair/', $name) === 1) {
                        $aliases = ['Repairs and Maintenance', 'Repairs & Maintenance', 'Maintenance', 'Repairs'];
                    } elseif (preg_match('/housekeep|clean/', $name) === 1) {
                        $aliases = ['Janitorial', 'Cleaning', 'Housekeeping'];
                    } elseif (preg_match('/salary|wage|staff/', $name) === 1) {
                        $aliases = ['Salaries', 'Payroll'];
                    } elseif (preg_match('/internet|wifi|phone/', $name) === 1) {
                        $aliases = ['Telephone', 'IT and Internet'];
                    }
                    foreach ($aliases as $alias) {
                        $matched = $this->findZohoAccountByName($operationalAccounts, $alias);
                        if ($matched) {
                            break;
                        }
                    }
                }
            }

            if ($matched) {
                $category->update(['zoho_account_id' => $matched['account_id']]);
            }
        }
    }

    public function autoMapAccounts(array $zohoAccounts): void
    {
        if ($zohoAccounts === []) {
            return;
        }

        foreach (Account::all() as $account) {
            if (!empty($account->zoho_account_id)) {
                continue;
            }

            $isCash = preg_match('/cash/i', (string) $account->name) === 1;
            $matched = $isCash
                ? ($this->findZohoAccountByName($zohoAccounts, 'Petty Cash')
                    ?? collect($zohoAccounts)->firstWhere('account_type', 'cash'))
                : ($this->findZohoAccountByName($zohoAccounts, 'Dream Land Hill Residency')
                    ?? $this->findZohoAccountByName($zohoAccounts, 'Dream Land'));

            if ($matched) {
                $account->update([
                    'zoho_account_id' => $matched['account_id'],
                    'zoho_payment_mode' => $account->zoho_payment_mode ?: ($isCash ? 'cash' : 'upi'),
                ]);
            }
        }
    }

    public function autoMapGstRates(array $zohoTaxes): void
    {
        if ($zohoTaxes === []) {
            return;
        }

        foreach (GstRate::all() as $rate) {
            if (!empty($rate->zoho_tax_id)) {
                continue;
            }

            $pct = (float) $rate->rate_percentage;
            if ($pct <= 0.0) {
                continue;
            }

            $matches = collect($zohoTaxes)->filter(
                fn (array $t): bool => abs(((float) $t['tax_percentage']) - $pct) < 0.01
            );

            $preferred = $matches->firstWhere('tax_type', 'tax_group') ?? $matches->first();
            if ($preferred) {
                $rate->update(['zoho_tax_id' => $preferred['tax_id']]);
            }
        }
    }

    /**
     * Resolve or create the Zoho Books contact for an invoice (single "Walk-in Guest" for one-time guests).
     */
    public function resolveCustomerId(Invoice $invoice): string
    {
        return $this->resolveCustomerIdForClient($invoice->client_id ? (int) $invoice->client_id : null);
    }

    /**
     * Resolve or create the Zoho Books contact for a registered client ID, or the shared "Walk-in Guest" contact when null.
     */
    public function resolveCustomerIdForClient(?int $clientId): string
    {
        if (!$clientId) {
            $cachedId = trim((string) Setting::get('zoho_walkin_contact_id', ''));
            if ($cachedId !== '') {
                return $cachedId;
            }

            $search = $this->request('GET', 'contacts', ['contact_name' => self::WALKIN_CONTACT_NAME]);
            foreach ($search['contacts'] ?? [] as $contact) {
                if (strcasecmp((string) ($contact['contact_name'] ?? ''), self::WALKIN_CONTACT_NAME) === 0) {
                    $contactId = (string) $contact['contact_id'];
                    Setting::set('zoho_walkin_contact_id', $contactId);

                    return $contactId;
                }
            }

            $created = $this->request('POST', 'contacts', [], [
                'contact_name' => self::WALKIN_CONTACT_NAME,
                'contact_type' => 'customer',
                'gst_treatment' => 'consumer',
            ]);
            $contactId = (string) ($created['contact']['contact_id'] ?? '');
            if ($contactId === '') {
                throw new RuntimeException('Failed to create Walk-in Guest contact in Zoho Books.');
            }
            Setting::set('zoho_walkin_contact_id', $contactId);

            return $contactId;
        }

        /** @var Client $client */
        $client = Client::findOrFail($clientId);
        if (!empty($client->zoho_contact_id)) {
            return (string) $client->zoho_contact_id;
        }

        $search = $this->request('GET', 'contacts', ['contact_name' => $client->name]);
        foreach ($search['contacts'] ?? [] as $contact) {
            $nameMatches = strcasecmp((string) ($contact['contact_name'] ?? ''), (string) $client->name) === 0;
            $gstMatches = !empty($client->gst_number)
                && strcasecmp((string) ($contact['gst_no'] ?? ''), (string) $client->gst_number) === 0;
            if ($nameMatches || $gstMatches) {
                $contactId = (string) $contact['contact_id'];
                $client->update(['zoho_contact_id' => $contactId]);

                return $contactId;
            }
        }

        $payload = [
            'contact_name' => $client->name,
            'contact_type' => 'customer',
            'gst_treatment' => !empty($client->gst_number) ? 'business_gst' : 'consumer',
        ];
        if (!empty($client->company_name)) {
            $payload['company_name'] = $client->company_name;
        }
        if (!empty($client->gst_number)) {
            $payload['gst_no'] = trim((string) $client->gst_number);
            $payload['place_of_supply'] = $this->gstStateCode($client->gst_number);
        }
        if (!empty($client->email) || !empty($client->phone)) {
            $payload['contact_persons'] = [[
                'first_name' => $client->name,
                'email' => $client->email ?: null,
                'phone' => $client->phone ?: null,
                'is_primary_contact' => true,
            ]];
        }

        $created = $this->request('POST', 'contacts', [], $payload);
        $contactId = (string) ($created['contact']['contact_id'] ?? '');
        if ($contactId === '') {
            throw new RuntimeException("Failed to create Zoho Books contact for {$client->name}.");
        }

        $client->update(['zoho_contact_id' => $contactId]);

        return $contactId;
    }

    /**
     * Non-blocking auto-sync wrapper used during advance creation.
     */
    public function tryAutoSyncAdvance(Advance $advance): void
    {
        if (!$this->isAutoSyncEnabled()) {
            return;
        }

        try {
            $this->syncAdvance($advance);
        } catch (Throwable $e) {
            Log::warning('Zoho Books auto-sync failed for advance #' . $advance->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Idempotently sync a booking advance as a Zoho Books Customer Advance (Receipt Voucher for GST GSTR-1 Table 11A).
     */
    public function syncAdvance(Advance $advance): Advance
    {
        $advance->refresh();
        if (!empty($advance->zoho_payment_id)) {
            return $advance->fresh(['client', 'gstRate', 'paymentMethod', 'rooms']);
        }

        // Guard against concurrent double-click / auto-sync + manual sync races creating duplicate Zoho advances.
        $lock = Cache::lock('zoho_sync_advance_' . $advance->id, 30);
        if (!$lock->get()) {
            throw new RuntimeException("Advance #{$advance->id} is already syncing to Zoho Books. Please wait a moment and refresh.");
        }

        try {
            $advance->refresh();
            if (!empty($advance->zoho_payment_id)) {
                return $advance->fresh(['client', 'gstRate', 'paymentMethod', 'rooms']);
            }

            $label = $advance->receipt_number ?: "Advance #{$advance->id}";
            [$payload, $zohoTaxId, $paymentMode] = $this->buildAdvancePayload($advance);

            $created = $this->request('POST', 'customerpayments', [], $payload);
            $paymentId = (string) ($created['payment']['payment_id'] ?? '');
            if ($paymentId === '') {
                throw new RuntimeException('Zoho Books did not return a payment_id for the customer advance.');
            }

            $returnedPaymentMode = $created['payment']['payment_mode'] ?? null;

            $advance->update([
                'zoho_payment_id' => $paymentId,
                'zoho_synced_at' => now(),
                'zoho_sync_error' => null,
            ]);

            EventLog::record(
                'zoho',
                'success',
                'zoho.advance.synced',
                sprintf(
                    'Synced %s (%s, ₹%s incl. GST) as Zoho Customer Advance (%s).',
                    $label,
                    $advance->customer_name,
                    number_format((float) $advance->amount, 2),
                    $paymentId
                ),
                'advance',
                $advance->id,
                "{$label} ({$advance->customer_name})",
                [
                    'zoho_payment_id' => $paymentId,
                    'payment_mode_sent' => $paymentMode,
                    'payment_mode_saved' => $returnedPaymentMode,
                    'account_zoho_payment_mode' => $advance->paymentMethod?->zoho_payment_mode,
                    'amount' => round((float) $advance->amount, 2),
                    'taxable_amount' => $advance->taxable_amount !== null ? round((float) $advance->taxable_amount, 2) : null,
                    'gst_amount' => $advance->gst_amount !== null ? round((float) $advance->gst_amount, 2) : null,
                    'date' => $advance->date,
                    'place_of_supply' => $payload['place_of_supply'],
                    'tax_id' => $zohoTaxId,
                ]
            );

            return $advance->fresh(['client', 'gstRate', 'paymentMethod', 'rooms']);
        } catch (Throwable $e) {
            $label = $advance->receipt_number ?: "Advance #{$advance->id}";
            $advance->update([
                'zoho_sync_error' => Str::limit($e->getMessage(), 1000),
            ]);

            EventLog::record(
                'zoho',
                'error',
                'zoho.advance.failed',
                $e->getMessage(),
                'advance',
                $advance->id,
                "{$label} ({$advance->customer_name})",
                [
                    'amount' => round((float) $advance->amount, 2),
                    'date' => $advance->date,
                    'gst_rate_id' => $advance->gst_rate_id,
                    'payment_method_id' => $advance->payment_method_id,
                ]
            );

            throw $e;
        } finally {
            $lock->release();
        }
    }

    /**
     * Build the Zoho Books Customer Advance create/update payload.
     *
     * @return array{0: array<string, mixed>, 1: ?string, 2: string}
     */
    protected function buildAdvancePayload(Advance $advance): array
    {
        $advance->load(['client', 'gstRate', 'paymentMethod', 'rooms']);
        $label = $advance->receipt_number ?: "Advance #{$advance->id}";

        if (!$advance->payment_method_id) {
            throw new RuntimeException("{$label} ({$advance->customer_name}) has no Payment Method account selected. Edit the advance to select an account and retry Zoho sync.");
        }

        [$zohoAccountId, $paymentMode] = $this->resolvePaymentAccountAndMode((int) $advance->payment_method_id);
        $customerId = $this->resolveCustomerIdForClient($advance->client_id ? (int) $advance->client_id : null);

        $zohoTaxId = null;
        if ($advance->gstRate && (float) $advance->gstRate->rate_percentage > 0) {
            if (empty($advance->gstRate->zoho_tax_id)) {
                $this->attemptLazyMetadataMap();
                $advance->gstRate->refresh();
            }
            if (empty($advance->gstRate->zoho_tax_id)) {
                throw new RuntimeException("GST Rate '{$advance->gstRate->name}' ({$advance->gstRate->rate_percentage}%) is not mapped to a Zoho tax/tax group. Configure it in Settings -> Zoho Books.");
            }
            $zohoTaxId = (string) $advance->gstRate->zoho_tax_id;
        }

        $roomList = $advance->rooms->pluck('room_number')->filter()->implode(', ');
        $description = "Booking Advance - {$advance->customer_name}"
            . ($roomList !== '' ? " (Rooms: {$roomList})" : '')
            . ($advance->booking_date ? " | Booking: {$advance->booking_date}" : '');

        $payload = [
            'customer_id' => $customerId,
            'payment_mode' => $paymentMode,
            'account_id' => $zohoAccountId,
            'amount' => round((float) $advance->amount, 2),
            'date' => $advance->date,
            'reference_number' => Str::limit(trim((string) ($advance->receipt_number ?: "ADV-{$advance->id}")), 100, ''),
            'description' => Str::limit($description, 500, ''),
            'is_advance_payment' => true,
            'place_of_supply' => $this->gstStateCode($advance->client?->gst_number),
        ];

        if ($zohoTaxId !== null) {
            $payload['tax_id'] = $zohoTaxId;
        }

        return [$payload, $zohoTaxId, $paymentMode];
    }

    /**
     * Push edits from an unapplied synced AIMS advance to Zoho Books via PUT /customerpayments/{id}.
     */
    public function updateZohoAdvance(Advance $advance): Advance
    {
        $advance->refresh();
        if (empty($advance->zoho_payment_id) || $advance->is_consumed || !empty($advance->zoho_applied_at)) {
            return $advance->fresh(['client', 'gstRate', 'paymentMethod', 'rooms']);
        }

        $zohoPaymentId = (string) $advance->zoho_payment_id;
        $label = $advance->receipt_number ?: "Advance #{$advance->id}";

        try {
            [$payload, $zohoTaxId, $paymentMode] = $this->buildAdvancePayload($advance);
            $this->request('PUT', "customerpayments/{$zohoPaymentId}", [], $payload);

            $advance->update([
                'zoho_synced_at' => now(),
                'zoho_sync_error' => null,
            ]);

            EventLog::record(
                'zoho',
                'success',
                'zoho.advance.updated',
                "Updated {$label} ({$advance->customer_name}) in Zoho Books (ID: {$zohoPaymentId}).",
                'advance',
                $advance->id,
                "{$label} ({$advance->customer_name})",
                [
                    'zoho_payment_id' => $zohoPaymentId,
                    'amount' => round((float) $advance->amount, 2),
                    'payment_mode' => $paymentMode,
                    'tax_id' => $zohoTaxId,
                ]
            );

            return $advance->fresh(['client', 'gstRate', 'paymentMethod', 'rooms']);
        } catch (Throwable $e) {
            $advance->update([
                'zoho_sync_error' => Str::limit($e->getMessage(), 1000),
            ]);

            EventLog::record(
                'zoho',
                'error',
                'zoho.advance.update_failed',
                "Zoho Books advance update failed for {$label}: {$e->getMessage()}",
                'advance',
                $advance->id,
                "{$label} ({$advance->customer_name})",
                ['zoho_payment_id' => $zohoPaymentId]
            );

            throw $e;
        }
    }

    /**
     * Non-blocking auto-sync wrapper used when editing an unapplied synced advance.
     */
    public function tryAutoSyncAdvanceUpdate(Advance $advance): void
    {
        if (!$this->isAutoSyncEnabled() || empty($advance->zoho_payment_id) || $advance->is_consumed || !empty($advance->zoho_applied_at)) {
            return;
        }

        try {
            $this->updateZohoAdvance($advance);
        } catch (Throwable $e) {
            Log::warning('Zoho Books auto-update failed for advance #' . $advance->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Non-blocking auto-sync wrapper used during invoice creation.
     */
    public function tryAutoSyncInvoice(Invoice $invoice): void
    {
        if (!$this->isAutoSyncEnabled()) {
            return;
        }

        try {
            $this->syncInvoice($invoice);
        } catch (Throwable $e) {
            Log::warning('Zoho Books auto-sync failed for invoice ' . $invoice->invoice_number . ': ' . $e->getMessage());
        }
    }

    /**
     * Non-blocking auto-sync wrapper used when adding a subsequent invoice payment.
     */
    public function tryAutoSyncPayment(Invoice $invoice, InvoicePayment $payment): void
    {
        if (!$this->isAutoSyncEnabled()) {
            return;
        }

        try {
            $this->syncInvoice($invoice);
        } catch (Throwable $e) {
            Log::warning('Zoho Books auto-sync failed for payment #' . $payment->id . ' on ' . $invoice->invoice_number . ': ' . $e->getMessage());
        }
    }

    /**
     * Non-blocking auto-sync wrapper used when editing an already-synced invoice.
     * Pushes line/total edits AND applies any newly linked advances or unsynced payments.
     */
    public function tryAutoSyncInvoiceUpdate(Invoice $invoice): void
    {
        if (!$this->isAutoSyncEnabled() || empty($invoice->zoho_invoice_id)) {
            return;
        }

        try {
            $this->syncInvoice($invoice, true);
        } catch (Throwable $e) {
            Log::warning('Zoho Books auto-update failed for invoice ' . $invoice->invoice_number . ': ' . $e->getMessage());
        }
    }

    /**
     * Non-blocking auto-sync wrapper used during expense creation.
     */
    public function tryAutoSyncExpense(Expense $expense): void
    {
        if (!$this->isAutoSyncEnabled()) {
            return;
        }

        try {
            $this->syncExpense($expense);
        } catch (Throwable $e) {
            Log::warning('Zoho Books auto-sync failed for expense #' . $expense->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Non-blocking auto-sync wrapper used when an already-synced expense is edited.
     */
    public function tryAutoSyncExpenseUpdate(Expense $expense): void
    {
        if (!$this->isAutoSyncEnabled() || empty($expense->zoho_expense_id)) {
            return;
        }

        try {
            $this->updateZohoExpense($expense);
        } catch (Throwable $e) {
            Log::warning('Zoho Books auto-sync update failed for expense #' . $expense->id . ': ' . $e->getMessage());
        }
    }

    /**
     * Build the Zoho Books payload for an operational expense or owner drawing.
     *
     * @return array{0: bool, 1: array<string, mixed>, 2: ExpenseCategory, 3: string}
     */
    protected function buildExpensePayload(Expense $expense): array
    {
        $expense->loadMissing(['category', 'paymentMethod']);

        if (!$expense->payment_method_id) {
            throw new RuntimeException('An expense must select a Payment Method account before syncing to Zoho Books.');
        }

        [$paidThroughAccountId] = $this->resolvePaymentAccountAndMode((int) $expense->payment_method_id);

        $category = $expense->category;
        if (!$category) {
            throw new RuntimeException("Expense category #{$expense->expense_category_id} not found.");
        }

        if (empty($category->zoho_account_id)) {
            $this->attemptLazyMetadataMap('expense');
            $category->refresh();
        }

        if (empty($category->zoho_account_id)) {
            throw new RuntimeException("Expense category '{$category->name}' is not mapped to a Zoho Books account. Map it in Settings -> Zoho Books.");
        }

        $mappedAccount = collect($this->getCachedExpenseAccounts())
            ->firstWhere('account_id', (string) $category->zoho_account_id);
        $mappedType = strtolower((string) ($mappedAccount['account_type'] ?? ''));
        $isOwnerDrawing = !$category->is_operational || $mappedType === 'equity';

        $refSource = trim((string) ($expense->utr_number ?: ($expense->invoice_reference ?: '')));
        $reference = Str::limit($refSource !== '' ? $refSource : (($isOwnerDrawing ? 'DRAW-' : 'EXP-') . $expense->id), 100, '');

        $descParts = array_filter([
            trim((string) ($expense->notes ?: $category->name)),
            !empty($expense->vendor_name) ? 'Vendor: ' . trim((string) $expense->vendor_name) : null,
            !empty($expense->vendor_gstin) ? 'GSTIN: ' . trim((string) $expense->vendor_gstin) : null,
            !empty($expense->invoice_reference) ? 'Bill: ' . trim((string) $expense->invoice_reference) : null,
            (float) ($expense->gst_amount ?? 0) > 0 ? 'Input GST: ₹' . number_format((float) $expense->gst_amount, 2) : null,
        ]);
        $description = Str::limit(implode(' | ', $descParts), 500, '');

        if ($isOwnerDrawing) {
            $payload = [
                'transaction_type' => 'owner_drawings',
                'from_account_id' => $paidThroughAccountId,
                'to_account_id' => (string) $category->zoho_account_id,
                'amount' => round((float) $expense->amount, 2),
                'date' => $expense->date,
                'reference_number' => $reference,
                'description' => $description,
            ];
        } else {
            $payload = [
                'account_id' => (string) $category->zoho_account_id,
                'paid_through_account_id' => $paidThroughAccountId,
                'amount' => round((float) $expense->amount, 2),
                'date' => $expense->date,
                'reference_number' => $reference,
                'description' => $description,
                'is_billable' => false,
            ];
        }

        return [$isOwnerDrawing, $payload, $category, $paidThroughAccountId];
    }

    /**
     * Idempotently sync an operational expense (POST /expenses) or Owner Drawing (POST /banktransactions).
     */
    public function syncExpense(Expense $expense): Expense
    {
        if (!empty($expense->zoho_expense_id)) {
            return $expense->fresh(['category', 'paymentMethod']);
        }

        $expense->load(['category', 'paymentMethod']);

        try {
            [$isOwnerDrawing, $payload, $category, $paidThroughAccountId] = $this->buildExpensePayload($expense);

            if ($isOwnerDrawing) {
                $created = $this->request('POST', 'banktransactions', [], $payload);
                $zohoId = (string) ($created['banktransaction']['transaction_id'] ?? $created['transaction']['transaction_id'] ?? '');
                if ($zohoId === '') {
                    throw new RuntimeException('Zoho Books did not return a banktransaction transaction_id.');
                }
                $syncType = 'owner_drawings';
            } else {
                $created = $this->request('POST', 'expenses', [], $payload);
                $zohoId = (string) ($created['expense']['expense_id'] ?? '');
                if ($zohoId === '') {
                    throw new RuntimeException('Zoho Books did not return an expense_id.');
                }
                $syncType = 'expense';
            }

            $expense->update([
                'zoho_expense_id' => $zohoId,
                'zoho_sync_type' => $syncType,
                'zoho_synced_at' => now(),
                'zoho_sync_error' => null,
            ]);

            EventLog::record(
                'zoho',
                'success',
                $isOwnerDrawing ? 'zoho.drawing.synced' : 'zoho.expense.synced',
                sprintf(
                    'Synced %s Expense #%d (%s, ₹%s) to Zoho Books (%s).',
                    $isOwnerDrawing ? 'Owner Drawing' : 'operational',
                    $expense->id,
                    $category->name,
                    number_format((float) $expense->amount, 2),
                    $zohoId
                ),
                'expense',
                $expense->id,
                "Expense #{$expense->id} ({$category->name})",
                [
                    'zoho_expense_id' => $zohoId,
                    'zoho_sync_type' => $syncType,
                    'amount' => round((float) $expense->amount, 2),
                    'date' => $expense->date,
                    'utr_number' => $expense->utr_number,
                    'paid_through_account_id' => $paidThroughAccountId,
                    'to_or_expense_account_id' => (string) $category->zoho_account_id,
                ]
            );

            return $expense->fresh(['category', 'paymentMethod']);
        } catch (Throwable $e) {
            $expense->update([
                'zoho_sync_error' => Str::limit($e->getMessage(), 1000),
            ]);

            $isDrawing = $expense->category && !$expense->category->is_operational;
            EventLog::record(
                'zoho',
                'error',
                $isDrawing ? 'zoho.drawing.failed' : 'zoho.expense.failed',
                $e->getMessage(),
                'expense',
                $expense->id,
                "Expense #{$expense->id} (" . ($expense->category?->name ?? 'Unknown') . ')',
                [
                    'amount' => round((float) $expense->amount, 2),
                    'date' => $expense->date,
                    'utr_number' => $expense->utr_number,
                    'payment_method_id' => $expense->payment_method_id,
                ]
            );

            throw $e;
        }
    }

    /**
     * Push updates for an already-synced operational expense or owner drawing to Zoho Books.
     */
    public function updateZohoExpense(Expense $expense): Expense
    {
        $zohoId = (string) ($expense->zoho_expense_id ?? '');
        if ($zohoId === '') {
            throw new RuntimeException("Expense #{$expense->id} is not linked to a Zoho Books record yet.");
        }

        $expense->load(['category', 'paymentMethod']);

        try {
            [$isOwnerDrawing, $payload, $category] = $this->buildExpensePayload($expense);
            $existingType = (string) ($expense->zoho_sync_type ?: 'expense');

            if (($existingType === 'owner_drawings') !== $isOwnerDrawing) {
                throw new RuntimeException('Cannot switch between Operational Expense and Owner Drawing on an already-synced Zoho Books record. Clear the Zoho link first if you need to re-sync under the other type.');
            }

            if ($isOwnerDrawing) {
                $this->request('PUT', "banktransactions/{$zohoId}", [], $payload);
            } else {
                $this->request('PUT', "expenses/{$zohoId}", [], $payload);
            }

            $expense->update([
                'zoho_synced_at' => now(),
                'zoho_sync_error' => null,
            ]);

            EventLog::record(
                'zoho',
                'success',
                $isOwnerDrawing ? 'zoho.drawing.updated' : 'zoho.expense.updated',
                sprintf(
                    'Updated %s Expense #%d (%s, ₹%s) in Zoho Books (%s).',
                    $isOwnerDrawing ? 'Owner Drawing' : 'operational',
                    $expense->id,
                    $category->name,
                    number_format((float) $expense->amount, 2),
                    $zohoId
                ),
                'expense',
                $expense->id,
                "Expense #{$expense->id} ({$category->name})",
                [
                    'zoho_expense_id' => $zohoId,
                    'zoho_sync_type' => $existingType,
                    'amount' => round((float) $expense->amount, 2),
                    'date' => $expense->date,
                ]
            );

            return $expense->fresh(['category', 'paymentMethod']);
        } catch (Throwable $e) {
            $expense->update([
                'zoho_sync_error' => Str::limit($e->getMessage(), 1000),
            ]);

            $isDrawing = $expense->category && !$expense->category->is_operational;
            EventLog::record(
                'zoho',
                'error',
                $isDrawing ? 'zoho.drawing.update_failed' : 'zoho.expense.update_failed',
                $e->getMessage(),
                'expense',
                $expense->id,
                "Expense #{$expense->id} (" . ($expense->category?->name ?? 'Unknown') . ')'
            );

            throw $e;
        }
    }

    /**
     * Idempotently sync an AIMS invoice and all unsynced initial, split, and subsequent payments to Zoho Books.
     */
    public function syncInvoice(Invoice $invoice, bool $updateExisting = false): Invoice
    {
        if ($invoice->isCancelled()) {
            throw new RuntimeException("Cannot sync cancelled invoice {$invoice->invoice_number} to Zoho Books.");
        }

        $invoice->loadMissing(['client', 'items.room', 'items.gstRate']);
        $invoice->load(['payments.account', 'advances.gstRate', 'advances.client', 'advances.paymentMethod', 'advances.rooms']);
        $didSyncWork = false;
        $advancesApplied = 0;
        $paymentsSynced = 0;

        try {
            $customerId = $this->resolveCustomerId($invoice);

            // Pre-flight validation BEFORE creating any invoice in Zoho so failures never leave orphan Zoho invoices behind.
            $linkedAdvanceTotal = round((float) $invoice->advances->sum('amount'), 2);
            $invoiceAdvancePaid = round((float) ($invoice->advance_paid ?? 0), 2);
            if ($invoiceAdvancePaid - $linkedAdvanceTotal > 0.01) {
                throw new RuntimeException(sprintf(
                    'Invoice %s has ₹%s recorded as advance received, but only ₹%s in linked Advance records. Link the advance record(s) before syncing to Zoho Books.',
                    $invoice->invoice_number,
                    number_format($invoiceAdvancePaid, 2),
                    number_format($linkedAdvanceTotal, 2)
                ));
            }

            $totalCollected = round(
                $invoiceAdvancePaid
                + (float) ($invoice->payment_amount ?? 0)
                + (float) ($invoice->split_payment_amount ?? 0)
                + (float) $invoice->payments->sum('amount'),
                2
            );
            $invoiceTotal = round((float) $invoice->total_amount, 2);
            if ($totalCollected > round($invoiceTotal + 0.01, 2)) {
                throw new RuntimeException(sprintf(
                    'Invoice %s has total advances + payments of ₹%s, which exceeds invoice total of ₹%s. Adjust the invoice total or payments before syncing to Zoho Books.',
                    $invoice->invoice_number,
                    number_format($totalCollected, 2),
                    number_format($invoiceTotal, 2)
                ));
            }

            foreach ($invoice->advances as $preAdv) {
                if ((float) $preAdv->amount <= 0 || !empty($preAdv->zoho_applied_at) || ($preAdv->status ?? 'active') === 'cancelled') {
                    continue;
                }

                $advLabel = $preAdv->receipt_number ?: "Advance #{$preAdv->id}";
                $advanceClientId = $preAdv->client_id ? (int) $preAdv->client_id : 0;
                $invoiceClientId = $invoice->client_id ? (int) $invoice->client_id : 0;
                if ($advanceClientId !== $invoiceClientId) {
                    $advContact = $preAdv->client?->name ?? self::WALKIN_CONTACT_NAME;
                    $invContact = $invoice->client?->name ?? self::WALKIN_CONTACT_NAME;
                    throw new RuntimeException(
                        "{$advLabel} belongs to '{$advContact}' while invoice {$invoice->invoice_number} is billed to '{$invContact}'. Match the client before syncing so Zoho Books can apply the advance credit."
                    );
                }
            }

            // Step A: Create invoice in Zoho ONLY if zoho_invoice_id is not already recorded
            $createdFreshInZoho = false;
            $zohoInvoiceSnapshot = null;
            if (empty($invoice->zoho_invoice_id)) {
                $payload = $this->buildInvoicePayload($invoice, $customerId, [], false);

                $created = $this->request('POST', 'invoices', [], $payload);
                $zohoInvoiceId = (string) ($created['invoice']['invoice_id'] ?? '');
                if ($zohoInvoiceId === '') {
                    throw new RuntimeException('Zoho Books did not return an invoice_id.');
                }

                // Save zoho_invoice_id immediately so a later payment failure never causes duplicate invoices on retry.
                $invoice->update(['zoho_invoice_id' => $zohoInvoiceId]);

                // Reconcile tiny GST/line-item rounding drift (₹0.01–₹1.00) while invoice is still Draft.
                $this->reconcileDraftRoundingDifference(
                    $invoice,
                    $zohoInvoiceId,
                    is_array($created['invoice'] ?? null) ? $created['invoice'] : [],
                    $payload
                );

                // Mark invoice as Sent so Zoho opens it for payments / receivables.
                $this->request('POST', "invoices/{$zohoInvoiceId}/status/sent");
                $createdFreshInZoho = true;
                $didSyncWork = true;
            } elseif ($updateExisting) {
                $zohoInvoiceSnapshot = $this->pushZohoInvoiceUpdate($invoice);
                $didSyncWork = true;
            }

            $zohoInvoiceId = (string) $invoice->zoho_invoice_id;
            $initialPaymentDate = $invoice->payment_date ?: $invoice->invoice_date;

            // Step A.5: Sync and apply any linked booking advances (Customer Advance credits) before checkout payments
            foreach ($invoice->advances as $advance) {
                if ((float) $advance->amount <= 0 || !empty($advance->zoho_applied_at) || ($advance->status ?? 'active') === 'cancelled') {
                    continue;
                }

                $wasAlreadySyncedInZoho = !empty($advance->zoho_payment_id);
                if (!$wasAlreadySyncedInZoho) {
                    $advance = $this->syncAdvance($advance);
                } else {
                    $detail = $this->request('GET', "customerpayments/{$advance->zoho_payment_id}");
                    $paymentData = is_array($detail['payment'] ?? null) ? $detail['payment'] : [];
                    $appliedToInvoices = is_array($paymentData['invoices'] ?? null) ? $paymentData['invoices'] : [];
                    $alreadyAppliedHere = false;
                    foreach ($appliedToInvoices as $appliedInvoice) {
                        if ((string) ($appliedInvoice['invoice_id'] ?? '') === $zohoInvoiceId) {
                            $alreadyAppliedHere = true;
                            break;
                        }
                    }

                    if ($alreadyAppliedHere) {
                        $advance->update([
                            'zoho_applied_at' => now(),
                            'zoho_sync_error' => null,
                        ]);
                        $didSyncWork = true;
                        continue;
                    }

                    if (isset($paymentData['unused_amount']) && (float) $paymentData['unused_amount'] + 0.01 < round((float) $advance->amount, 2)) {
                        throw new RuntimeException(sprintf(
                            '%s only has ₹%s unused credit in Zoho Books (needs ₹%s). It may already be applied to another invoice.',
                            $advance->receipt_number ?: "Advance #{$advance->id}",
                            number_format((float) $paymentData['unused_amount'], 2),
                            number_format((float) $advance->amount, 2)
                        ));
                    }
                }

                $this->request('POST', "invoices/{$zohoInvoiceId}/credits", [], [
                    'invoice_payments' => [[
                        'payment_id' => (string) $advance->zoho_payment_id,
                        'amount_applied' => round((float) $advance->amount, 2),
                    ]],
                ]);

                $advance->update([
                    'zoho_applied_at' => now(),
                    'zoho_sync_error' => null,
                ]);
                $didSyncWork = true;
                $advancesApplied++;
            }

            $hasUnsyncedInitial = (float) ($invoice->payment_amount ?? 0) > 0 && empty($invoice->zoho_payment_id);
            $hasUnsyncedSplit = (float) ($invoice->split_payment_amount ?? 0) > 0 && empty($invoice->zoho_split_payment_id);
            $hasUnsyncedSubsequent = $invoice->payments->contains(fn (InvoicePayment $p): bool => (float) $p->amount > 0 && empty($p->zoho_payment_id));
            $hasUnsyncedPayments = $hasUnsyncedInitial || $hasUnsyncedSplit || $hasUnsyncedSubsequent;

            if ($hasUnsyncedPayments && !$createdFreshInZoho) {
                if ($zohoInvoiceSnapshot === null) {
                    $existingResp = $this->request('GET', "invoices/{$zohoInvoiceId}");
                    $zohoInvoiceSnapshot = is_array($existingResp['invoice'] ?? null) ? $existingResp['invoice'] : [];
                }

                $zohoStatus = strtolower((string) ($zohoInvoiceSnapshot['status'] ?? ''));
                $zohoBalance = isset($zohoInvoiceSnapshot['balance']) ? round((float) $zohoInvoiceSnapshot['balance'], 2) : null;

                if ($zohoStatus === 'paid' || ($zohoBalance !== null && $zohoBalance <= 0.01)) {
                    $reconcileUpdates = [];
                    if ($hasUnsyncedInitial) {
                        $reconcileUpdates['zoho_payment_id'] = 'ZOHO_PAID';
                    }
                    if ($hasUnsyncedSplit) {
                        $reconcileUpdates['zoho_split_payment_id'] = 'ZOHO_PAID';
                    }
                    if ($reconcileUpdates !== []) {
                        $invoice->update($reconcileUpdates);
                    }
                    if ($hasUnsyncedSubsequent) {
                        foreach ($invoice->payments as $subPayment) {
                            if ((float) $subPayment->amount > 0 && empty($subPayment->zoho_payment_id)) {
                                $subPayment->update(['zoho_payment_id' => 'ZOHO_PAID']);
                            }
                        }
                    }

                    EventLog::record(
                        'zoho',
                        'info',
                        'zoho.invoice.payments_reconciled',
                        "Invoice {$invoice->invoice_number} is already paid in Zoho Books (ID: {$zohoInvoiceId}); marked local payment records as reconciled to prevent duplicate payments.",
                        'invoice',
                        $invoice->id,
                        $invoice->invoice_number,
                        ['zoho_invoice_id' => $zohoInvoiceId, 'zoho_status' => $zohoStatus, 'zoho_balance' => $zohoBalance]
                    );
                    $didSyncWork = true;
                }
            }

            $paymentCustomerId = !empty($zohoInvoiceSnapshot['customer_id'])
                ? (string) $zohoInvoiceSnapshot['customer_id']
                : $customerId;

            // Step B: Sync initial payment once
            if ((float) ($invoice->payment_amount ?? 0) > 0 && empty($invoice->zoho_payment_id)) {
                $paymentId = $this->createZohoPayment(
                    $paymentCustomerId,
                    $zohoInvoiceId,
                    (float) $invoice->payment_amount,
                    $initialPaymentDate,
                    $invoice->payment_method_id,
                    $invoice->invoice_number,
                );
                $invoice->update(['zoho_payment_id' => $paymentId]);
                $didSyncWork = true;
                $paymentsSynced++;
            }

            // Step C: Sync split payment once
            if ((float) ($invoice->split_payment_amount ?? 0) > 0 && empty($invoice->zoho_split_payment_id)) {
                $splitPaymentId = $this->createZohoPayment(
                    $paymentCustomerId,
                    $zohoInvoiceId,
                    (float) $invoice->split_payment_amount,
                    $initialPaymentDate,
                    $invoice->split_payment_method_id,
                    $invoice->invoice_number . '-SPLIT',
                );
                $invoice->update(['zoho_split_payment_id' => $splitPaymentId]);
                $didSyncWork = true;
                $paymentsSynced++;
            }

            // Step D: Sync any unsynced subsequent InvoicePayment entries
            foreach ($invoice->payments as $subPayment) {
                if ((float) $subPayment->amount > 0 && empty($subPayment->zoho_payment_id)) {
                    $subZohoPaymentId = $this->createZohoPayment(
                        $paymentCustomerId,
                        $zohoInvoiceId,
                        (float) $subPayment->amount,
                        $subPayment->payment_date,
                        $subPayment->payment_method_id,
                        $subPayment->notes ?: ($invoice->invoice_number . '-PAY-' . $subPayment->id),
                    );
                    $subPayment->update(['zoho_payment_id' => $subZohoPaymentId]);
                    $didSyncWork = true;
                    $paymentsSynced++;
                }
            }

            $invoice->update([
                'zoho_synced_at' => now(),
                'zoho_sync_error' => null,
            ]);

            if ($didSyncWork) {
                $summaryParts = [];
                if ($advancesApplied > 0) {
                    $summaryParts[] = "{$advancesApplied} advance credit(s) applied";
                }
                if ($paymentsSynced > 0) {
                    $summaryParts[] = "{$paymentsSynced} payment(s)";
                }

                EventLog::record(
                    'zoho',
                    'success',
                    'zoho.invoice.synced',
                    "Synced invoice {$invoice->invoice_number} to Zoho Books ({$zohoInvoiceId})"
                        . ($summaryParts !== [] ? ' with ' . implode(' and ', $summaryParts) . '.' : '.'),
                    'invoice',
                    $invoice->id,
                    $invoice->invoice_number,
                    [
                        'zoho_invoice_id' => $zohoInvoiceId,
                        'advances_applied' => $advancesApplied,
                        'payments_synced' => $paymentsSynced,
                        'total_amount' => round((float) $invoice->total_amount, 2),
                    ]
                );
            }

            return $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances.gstRate', 'advances.client', 'advances.paymentMethod']);
        } catch (Throwable $e) {
            $invoice->update([
                'zoho_sync_error' => Str::limit($e->getMessage(), 1000),
            ]);

            EventLog::record(
                'zoho',
                'error',
                'zoho.invoice.failed',
                $e->getMessage(),
                'invoice',
                $invoice->id,
                $invoice->invoice_number,
                ['zoho_invoice_id' => $invoice->zoho_invoice_id]
            );

            throw $e;
        }
    }

    /**
     * Push edits from an already-synced AIMS invoice to Zoho Books via PUT /invoices/{id}, preserving line_item_id values.
     */
    public function updateZohoInvoice(Invoice $invoice): Invoice
    {
        if (empty($invoice->zoho_invoice_id)) {
            return $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
        }

        $this->pushZohoInvoiceUpdate($invoice);

        return $invoice->fresh(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances']);
    }

    /**
     * Fetch the current Zoho invoice snapshot and push edits safely (preserving customer_id when payments/credits exist,
     * and skipping PUT when the invoice is already paid and its total matches AIMS).
     *
     * @return array<string, mixed>
     */
    protected function pushZohoInvoiceUpdate(Invoice $invoice): array
    {
        $invoice->load(['client', 'items.room', 'items.gstRate', 'payments.account', 'advances.gstRate', 'advances.client', 'advances.paymentMethod', 'advances.rooms']);

        try {
            $zohoInvoiceId = (string) $invoice->zoho_invoice_id;
            $customerId = $this->resolveCustomerId($invoice);

            $existingResp = $this->request('GET', "invoices/{$zohoInvoiceId}");
            $existingInvoice = is_array($existingResp['invoice'] ?? null) ? $existingResp['invoice'] : [];
            $existingLines = array_values(is_array($existingInvoice['line_items'] ?? null) ? $existingInvoice['line_items'] : []);
            $existingStatus = strtolower((string) ($existingInvoice['status'] ?? ''));
            $existingBalance = isset($existingInvoice['balance']) ? round((float) $existingInvoice['balance'], 2) : null;
            $existingTotal = isset($existingInvoice['total']) ? round((float) $existingInvoice['total'], 2) : null;
            $hasExistingPaymentsOrCredits = (float) ($existingInvoice['payment_made'] ?? 0) > 0.009
                || (float) ($existingInvoice['credits_applied'] ?? 0) > 0.009
                || in_array($existingStatus, ['paid', 'partially_paid'], true);

            if ($hasExistingPaymentsOrCredits && !empty($existingInvoice['customer_id'])) {
                $customerId = (string) $existingInvoice['customer_id'];
            }

            if (
                $existingStatus === 'paid'
                && $existingBalance !== null
                && $existingBalance <= 0.01
                && $existingTotal !== null
                && abs($existingTotal - round((float) $invoice->total_amount, 2)) <= 0.05
            ) {
                $invoice->update([
                    'zoho_synced_at' => now(),
                    'zoho_sync_error' => null,
                ]);

                return $existingInvoice;
            }

            $payload = $this->buildInvoicePayload($invoice, $customerId, $existingLines, true);
            $updatedResp = $this->request('PUT', "invoices/{$zohoInvoiceId}", [], $payload);
            $updatedInvoice = is_array($updatedResp['invoice'] ?? null) ? $updatedResp['invoice'] : $existingInvoice;

            $this->reconcileDraftRoundingDifference(
                $invoice,
                $zohoInvoiceId,
                $updatedInvoice,
                $payload
            );

            $invoice->update([
                'zoho_synced_at' => now(),
                'zoho_sync_error' => null,
            ]);

            EventLog::record(
                'zoho',
                'success',
                'zoho.invoice.updated',
                "Updated invoice {$invoice->invoice_number} in Zoho Books (ID: {$zohoInvoiceId}).",
                'invoice',
                $invoice->id,
                $invoice->invoice_number,
                [
                    'zoho_invoice_id' => $zohoInvoiceId,
                    'total_amount' => round((float) $invoice->total_amount, 2),
                    'adjustment' => round((float) ($invoice->adjustment ?? 0), 2),
                ]
            );

            return $updatedInvoice;
        } catch (Throwable $e) {
            $invoice->update([
                'zoho_sync_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            EventLog::record(
                'zoho',
                'error',
                'zoho.invoice.update_failed',
                "Zoho Books invoice update failed for {$invoice->invoice_number}: {$e->getMessage()}",
                'invoice',
                $invoice->id,
                $invoice->invoice_number,
                ['zoho_invoice_id' => $invoice->zoho_invoice_id]
            );

            throw $e;
        }
    }

    /**
     * Build the Zoho Books invoice create/update JSON payload from an AIMS Invoice model.
     *
     * @param  array<int, array<string, mixed>>  $existingZohoLineItems
     * @return array<string, mixed>
     */
    protected function buildInvoicePayload(
        Invoice $invoice,
        string $customerId,
        array $existingZohoLineItems = [],
        bool $forUpdate = false,
    ): array {
        $lineItems = [];
        foreach (array_values($invoice->items->all()) as $idx => $item) {
            $lineName = $item->isAddon()
                ? ($item->description ?: 'Additional Charge')
                : ('Room ' . ($item->room?->room_number ?? 'N/A') . ($item->room?->room_type ? " ({$item->room->room_type})" : ''));
            $line = [
                'name' => $lineName,
                'rate' => round((float) $item->base_rate, 2),
                'quantity' => (int) $item->nights,
                'hsn_or_sac' => (string) ($item->sac_code ?: '996311'),
            ];

            $existingLineId = $existingZohoLineItems[$idx]['line_item_id'] ?? null;
            if (!empty($existingLineId)) {
                $line['line_item_id'] = (string) $existingLineId;
            }

            if (!empty($item->discount_type) && (float) ($item->discount_value ?? 0) > 0) {
                $line['discount'] = $item->discount_type === 'percentage'
                    ? ((float) $item->discount_value . '%')
                    : round((float) $item->discount_value, 2);
            } elseif ($forUpdate) {
                $line['discount'] = 0;
            }

            if ($item->gstRate && (float) $item->gstRate->rate_percentage > 0) {
                if (empty($item->gstRate->zoho_tax_id)) {
                    $this->attemptLazyMetadataMap();
                    $item->gstRate->refresh();
                }
                if (empty($item->gstRate->zoho_tax_id)) {
                    throw new RuntimeException("GST Rate '{$item->gstRate->name}' ({$item->gstRate->rate_percentage}%) is not mapped to a Zoho tax/tax group. Configure it in Settings -> Zoho Books.");
                }
                $line['tax_id'] = (string) $item->gstRate->zoho_tax_id;
            }

            $lineItems[] = $line;
        }

        $notesParts = [];
        if (!$invoice->client_id && !empty($invoice->client_name)) {
            $notesParts[] = 'Guest: ' . $invoice->client_name;
        }
        if ($invoice->check_in_date || $invoice->check_out_date) {
            $notesParts[] = trim('Stay: ' . ($invoice->check_in_date ?: '-') . ' to ' . ($invoice->check_out_date ?: '-'));
        }
        if ((float) ($invoice->advance_paid ?? 0) > 0) {
            $voucherRefs = $invoice->advances
                ->map(fn (Advance $adv): string => ($adv->receipt_number ?: "ADV-{$adv->id}") . ' (' . $adv->date . ')')
                ->implode(', ');
            $notesParts[] = 'Less Advance Received: ₹' . number_format((float) $invoice->advance_paid, 2)
                . ($voucherRefs !== '' ? " [{$voucherRefs}]" : '');
        }
        if (!empty($invoice->customer_notes)) {
            $notesParts[] = (string) $invoice->customer_notes;
        }

        // Intentionally omit `invoice_number` and `ignore_auto_number_generation` so Zoho keeps/assigns its own number
        // and AIMS keeps its own invoice_number untouched.
        $payload = [
            'customer_id' => $customerId,
            'reference_number' => $invoice->invoice_number,
            'date' => $invoice->invoice_date,
            'due_date' => $invoice->invoice_date,
            'place_of_supply' => $this->gstStateCode($invoice->client?->gst_number),
            'gst_treatment' => !empty($invoice->client?->gst_number) ? 'business_gst' : 'consumer',
            'is_discount_before_tax' => true,
            'discount_type' => 'item_level',
            'line_items' => $lineItems,
        ];

        if (!empty($invoice->client?->gst_number)) {
            $payload['gst_no'] = trim((string) $invoice->client->gst_number);
        }

        if ($forUpdate) {
            $payload['adjustment'] = round((float) ($invoice->adjustment ?? 0), 2);
            $payload['adjustment_description'] = 'Adjustment';
            $payload['notes'] = implode("\n", $notesParts);
            $payload['reason'] = 'Updated in DLHR AIMS';
        } else {
            if (abs((float) ($invoice->adjustment ?? 0)) > 0.0001) {
                $payload['adjustment'] = round((float) $invoice->adjustment, 2);
                $payload['adjustment_description'] = 'Adjustment';
            }
            if ($notesParts !== []) {
                $payload['notes'] = implode("\n", $notesParts);
            }
        }

        return $payload;
    }

    /**
     * Adjust small Zoho draft GST/line-item rounding drift (₹0.01–₹1.00) so Zoho total matches AIMS to the paisa.
     */
    protected function reconcileDraftRoundingDifference(
        Invoice $invoice,
        string $zohoInvoiceId,
        array $createdInvoice,
        array $originalPayload,
    ): void {
        if (!isset($createdInvoice['total']) || !is_numeric($createdInvoice['total'])) {
            return;
        }

        $zohoTotal = round((float) $createdInvoice['total'], 2);
        $aimsTotal = round((float) $invoice->total_amount, 2);
        $roundingDiff = round($aimsTotal - $zohoTotal, 2);

        if (abs($roundingDiff) < 0.01 || abs($roundingDiff) > 1.00) {
            return;
        }

        $baseAdjustment = isset($createdInvoice['adjustment']) && is_numeric($createdInvoice['adjustment'])
            ? (float) $createdInvoice['adjustment']
            : round((float) ($invoice->adjustment ?? 0), 2);
        $newAdjustment = round($baseAdjustment + $roundingDiff, 2);

        $updatePayload = $originalPayload;
        unset($updatePayload['invoice_number'], $updatePayload['ignore_auto_number_generation']);

        $createdLineItems = array_values($createdInvoice['line_items'] ?? []);
        if ($createdLineItems !== [] && !empty($updatePayload['line_items'])) {
            foreach ($updatePayload['line_items'] as $idx => $line) {
                $zohoLineId = $createdLineItems[$idx]['line_item_id'] ?? null;
                if (!empty($zohoLineId)) {
                    $updatePayload['line_items'][$idx]['line_item_id'] = (string) $zohoLineId;
                }
            }
        }

        $updatePayload['adjustment'] = $newAdjustment;
        $updatePayload['adjustment_description'] = abs($baseAdjustment) > 0.0001
            ? 'Adjustment'
            : 'Rounding Adjustment';

        try {
            $this->request('PUT', "invoices/{$zohoInvoiceId}", [], $updatePayload);

            EventLog::record(
                'zoho',
                'info',
                'zoho.invoice.rounding_adjusted',
                sprintf(
                    'Adjusted rounding diff of ₹%s on draft invoice %s (Zoho %s: ₹%s -> ₹%s).',
                    number_format($roundingDiff, 2),
                    $invoice->invoice_number,
                    $zohoInvoiceId,
                    number_format($zohoTotal, 2),
                    number_format($aimsTotal, 2)
                ),
                'invoice',
                $invoice->id,
                $invoice->invoice_number,
                [
                    'zoho_invoice_id' => $zohoInvoiceId,
                    'zoho_total_before' => $zohoTotal,
                    'aims_total' => $aimsTotal,
                    'rounding_diff' => $roundingDiff,
                    'new_adjustment' => $newAdjustment,
                ]
            );
        } catch (Throwable $e) {
            Log::warning("Zoho Books rounding adjustment failed for invoice {$invoice->invoice_number}: {$e->getMessage()}");

            EventLog::record(
                'zoho',
                'warning',
                'zoho.invoice.rounding_failed',
                "Could not adjust rounding diff ({$roundingDiff}) for {$invoice->invoice_number}: {$e->getMessage()}",
                'invoice',
                $invoice->id,
                $invoice->invoice_number,
                [
                    'zoho_invoice_id' => $zohoInvoiceId,
                    'zoho_total_before' => $zohoTotal,
                    'aims_total' => $aimsTotal,
                    'rounding_diff' => $roundingDiff,
                ]
            );
        }
    }

    protected function createZohoPayment(
        string $customerId,
        string $zohoInvoiceId,
        float $amount,
        string $date,
        ?int $aimsAccountId,
        ?string $referenceNumber = null,
    ): string {
        [$zohoAccountId, $paymentMode] = $this->resolvePaymentAccountAndMode($aimsAccountId);

        $payload = [
            'customer_id' => $customerId,
            'payment_mode' => $paymentMode,
            'account_id' => $zohoAccountId,
            'amount' => round($amount, 2),
            'date' => $date,
            'invoices' => [[
                'invoice_id' => $zohoInvoiceId,
                'amount_applied' => round($amount, 2),
            ]],
        ];

        if ($referenceNumber !== null && trim($referenceNumber) !== '') {
            $payload['reference_number'] = Str::limit(trim($referenceNumber), 100, '');
        }

        $created = $this->request('POST', 'customerpayments', [], $payload);
        $paymentId = (string) ($created['payment']['payment_id'] ?? '');
        if ($paymentId === '') {
            throw new RuntimeException('Zoho Books did not return a payment_id.');
        }

        return $paymentId;
    }

    /**
     * Void an invoice in Zoho Books (keeps serial number for audit trail without deleting).
     */
    public function voidInvoice(string $zohoInvoiceId): void
    {
        $this->request('POST', "invoices/{$zohoInvoiceId}/status/void");

        EventLog::record(
            'zoho',
            'warning',
            'zoho.invoice.voided',
            "Voided invoice {$zohoInvoiceId} in Zoho Books.",
            'zoho_invoice',
            null,
            $zohoInvoiceId,
            ['zoho_invoice_id' => $zohoInvoiceId]
        );
    }

    /**
     * Delete a customer payment / advance in Zoho Books (only call after explicit user confirmation).
     */
    public function deleteCustomerPayment(string $zohoPaymentId): void
    {
        $this->request('DELETE', "customerpayments/{$zohoPaymentId}");

        EventLog::record(
            'zoho',
            'warning',
            'zoho.payment.deleted',
            "Deleted customer payment/advance {$zohoPaymentId} in Zoho Books.",
            'zoho_payment',
            null,
            $zohoPaymentId,
            ['zoho_payment_id' => $zohoPaymentId]
        );
    }

    /**
     * Fetch all Zoho Books invoices dated within [$startDate, $endDate].
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchInvoicesForPeriod(string $startDate, string $endDate): array
    {
        $items = [];
        $page = 1;

        do {
            $resp = $this->request('GET', 'invoices', [
                'date_start' => $startDate,
                'date_end' => $endDate,
                'page' => $page,
                'per_page' => 200,
            ]);
            foreach ($resp['invoices'] ?? [] as $inv) {
                $items[] = $inv;
            }
            $hasMore = (bool) ($resp['page_context']['has_more_page'] ?? false);
            $page++;
        } while ($hasMore && $page <= 10);

        return $items;
    }

    /**
     * Fetch all Zoho Books customer payments (including advances) dated within [$startDate, $endDate].
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchCustomerPaymentsForPeriod(string $startDate, string $endDate): array
    {
        $items = [];
        $page = 1;

        do {
            $resp = $this->request('GET', 'customerpayments', [
                'page' => $page,
                'per_page' => 200,
                'sort_column' => 'date',
                'sort_order' => 'D',
            ]);

            $reachedBeforeStart = false;
            foreach ($resp['customerpayments'] ?? [] as $payment) {
                $date = (string) ($payment['date'] ?? '');
                if ($date !== '' && $date < $startDate) {
                    $reachedBeforeStart = true;
                    continue;
                }
                if ($date !== '' && $date <= $endDate) {
                    $items[] = $payment;
                }
            }

            $hasMore = !$reachedBeforeStart && (bool) ($resp['page_context']['has_more_page'] ?? false);
            $page++;
        } while ($hasMore && $page <= 10);

        return $items;
    }

    /**
     * Compare AIMS vs Zoho Books for a given date range and report discrepancies (read-only).
     *
     * @return array<string, mixed>
     */
    public function reconcileMonth(string $startDate, string $endDate): array
    {
        $aimsInvoices = Invoice::with(['client', 'advances'])
            ->active()
            ->whereBetween('invoice_date', [$startDate, $endDate])
            ->orderBy('invoice_date')
            ->get();

        $aimsAdvances = Advance::with(['invoice', 'gstRate'])
            ->whereBetween('date', [$startDate, $endDate])
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->orderBy('date')
            ->get();

        $zohoInvoices = array_values(array_filter(
            $this->fetchInvoicesForPeriod($startDate, $endDate),
            fn (array $i): bool => strtolower((string) ($i['status'] ?? '')) !== 'void'
        ));

        $zohoPayments = $this->fetchCustomerPaymentsForPeriod($startDate, $endDate);
        $zohoAdvances = array_values(array_filter(
            $zohoPayments,
            fn (array $p): bool => !empty($p['is_advance_payment'])
        ));

        $aimsInvoiceTotal = round((float) $aimsInvoices->sum('total_amount'), 2);
        $zohoInvoiceTotal = round(array_sum(array_map(fn (array $i): float => (float) ($i['total'] ?? 0), $zohoInvoices)), 2);

        $aimsAdvanceTotal = round((float) $aimsAdvances->sum('amount'), 2);
        $zohoAdvanceTotal = round(array_sum(array_map(fn (array $p): float => (float) ($p['amount'] ?? 0), $zohoAdvances)), 2);

        $aimsInvoiceGst = round((float) $aimsInvoices->sum('gst_amount'), 2);
        $aimsAdvGstReceived = round((float) $aimsAdvances->sum('gst_amount'), 2);
        $aimsAdvGstAdjusted = round((float) Advance::whereNotNull('invoice_id')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->whereHas('invoice', fn ($q) => $q->active()->whereBetween('invoice_date', [$startDate, $endDate]))
            ->sum('gst_amount'), 2);
        $aimsNetGst = round(max(0.0, $aimsInvoiceGst + $aimsAdvGstReceived - $aimsAdvGstAdjusted), 2);

        $zohoAdvById = [];
        $zohoRefCounts = [];
        $lowercaseModePayments = [];
        $advancesMissingTax = [];
        foreach ($zohoPayments as $p) {
            $mode = (string) ($p['payment_mode'] ?? '');
            if ($mode === 'upi' || $mode === 'cash') {
                $lowercaseModePayments[] = $p;
            }
            if (!empty($p['is_advance_payment'])) {
                $pid = (string) ($p['payment_id'] ?? '');
                $zohoAdvById[$pid] = $p;
                $ref = trim((string) ($p['reference_number'] ?? ''));
                if ($ref !== '') {
                    $zohoRefCounts[$ref] = ($zohoRefCounts[$ref] ?? 0) + 1;
                }
            }
        }

        $linkedAdvanceIds = Advance::whereNotNull('zoho_payment_id')
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'cancelled'))
            ->pluck('zoho_payment_id')
            ->map(fn ($v) => (string) $v)
            ->all();
        $linkedAdvanceSet = array_flip($linkedAdvanceIds);

        $orphanZohoAdvances = [];
        $duplicateRefAdvances = [];
        $unappliedConsumedAdvances = [];
        $detailChecks = 0;
        foreach ($zohoAdvances as $zp) {
            $pid = (string) ($zp['payment_id'] ?? '');
            $ref = trim((string) ($zp['reference_number'] ?? ''));
            if (!isset($linkedAdvanceSet[$pid])) {
                $orphanZohoAdvances[] = $zp;
            }
            if ($ref !== '' && ($zohoRefCounts[$ref] ?? 0) > 1) {
                $duplicateRefAdvances[] = $zp;
            }
            $aimsAdv = $aimsAdvances->firstWhere('zoho_payment_id', $pid);
            if ($aimsAdv && ($aimsAdv->is_consumed || ($aimsAdv->status ?? 'active') === 'consumed') && (float) ($zp['unused_amount'] ?? 0) > 0.01) {
                $unappliedConsumedAdvances[] = [
                    'aims' => $aimsAdv,
                    'zoho' => $zp,
                ];
            }
            $hasTaxFields = array_key_exists('tax_id', $zp) || array_key_exists('tax_name', $zp);
            if ($hasTaxFields) {
                if (($zp['tax_id'] ?? '') === '' && empty($zp['tax_name'])) {
                    $advancesMissingTax[] = $zp;
                }
            } elseif ($pid !== '' && $detailChecks < 40) {
                $detailChecks++;
                try {
                    $detail = $this->request('GET', "customerpayments/{$pid}");
                    $paymentDetail = is_array($detail['payment'] ?? null) ? $detail['payment'] : [];
                    if (($paymentDetail['tax_id'] ?? '') === '' && empty($paymentDetail['tax_name'])) {
                        $advancesMissingTax[] = $zp;
                    }
                } catch (Throwable) {
                    // Skip flagging on transient detail lookup errors instead of reporting false positives.
                }
            }
        }

        $unlinkedAimsInvoices = $aimsInvoices->filter(fn (Invoice $i): bool => empty($i->zoho_invoice_id))->values();
        $zohoByRef = [];
        $zohoByDateTotal = [];
        foreach ($zohoInvoices as $zi) {
            $ref = trim((string) ($zi['reference_number'] ?? ''));
            if ($ref !== '') {
                $zohoByRef[$ref] = $zi;
            }
            $key = ($zi['date'] ?? '') . '|' . number_format((float) ($zi['total'] ?? 0), 2, '.', '');
            $zohoByDateTotal[$key][] = $zi;
        }

        $matchSuggestions = [];
        foreach ($unlinkedAimsInvoices as $ai) {
            $key = $ai->invoice_date . '|' . number_format((float) $ai->total_amount, 2, '.', '');
            $candidate = $zohoByRef[$ai->invoice_number] ?? (isset($zohoByDateTotal[$key]) && count($zohoByDateTotal[$key]) === 1 ? $zohoByDateTotal[$key][0] : null);
            $matchSuggestions[$ai->id] = $candidate;
        }

        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'aims_invoice_count' => $aimsInvoices->count(),
            'zoho_invoice_count' => count($zohoInvoices),
            'aims_invoice_total' => $aimsInvoiceTotal,
            'zoho_invoice_total' => $zohoInvoiceTotal,
            'invoice_total_diff' => round($zohoInvoiceTotal - $aimsInvoiceTotal, 2),
            'aims_advance_count' => $aimsAdvances->count(),
            'zoho_advance_count' => count($zohoAdvances),
            'aims_advance_total' => $aimsAdvanceTotal,
            'zoho_advance_total' => $zohoAdvanceTotal,
            'advance_total_diff' => round($zohoAdvanceTotal - $aimsAdvanceTotal, 2),
            'aims_invoice_gst' => $aimsInvoiceGst,
            'aims_adv_gst_received' => $aimsAdvGstReceived,
            'aims_adv_gst_adjusted' => $aimsAdvGstAdjusted,
            'aims_net_gst' => $aimsNetGst,
            'unlinked_aims_invoices' => $unlinkedAimsInvoices,
            'match_suggestions' => $matchSuggestions,
            'orphan_zoho_advances' => $orphanZohoAdvances,
            'duplicate_ref_advances' => $duplicateRefAdvances,
            'unapplied_consumed_advances' => $unappliedConsumedAdvances,
            'lowercase_mode_payments' => $lowercaseModePayments,
            'zoho_advances_missing_tax' => $advancesMissingTax,
            'zoho_open_invoices' => array_values(array_filter($zohoInvoices, fn (array $i): bool => (float) ($i['balance'] ?? 0) > 0.01)),
        ];
    }

    public function getSyncStartDate(): string
    {
        $configured = trim((string) Setting::get('zoho_sync_start_date', '2026-12-01'));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $configured) ? $configured : '2026-12-01';
    }

    /**
     * Retry unsynced or failed advances, invoices, and expenses in a bounded batch (safe for FTP/shared hosting timeouts).
     * Only considers records on or after $startDate (defaults to the configured Zoho sync cutoff date) so historical pre-Zoho records are never accidentally pushed.
     *
     * @return array{advances_synced: int, invoices_synced: int, expenses_synced: int, errors: array<int, string>}
     */
    public function syncPendingBatch(int $limit = 25, ?string $startDate = null, ?string $endDate = null): array
    {
        $remaining = max(1, $limit);
        $cutoff = $startDate ?: $this->getSyncStartDate();
        $advancesSynced = 0;
        $invoicesSynced = 0;
        $expensesSynced = 0;
        $errors = [];

        // 1. Sync pending/errored advances first so invoices can apply their credits cleanly
        $pendingAdvances = Advance::whereNull('zoho_payment_id')
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
            })
            ->whereDate('date', '>=', $cutoff)
            ->when($endDate !== null, fn ($q) => $q->whereDate('date', '<=', $endDate))
            ->whereNotNull('payment_method_id')
            ->orderBy('date')
            ->limit($remaining)
            ->get();

        foreach ($pendingAdvances as $advance) {
            try {
                $this->syncAdvance($advance);
                $advancesSynced++;
            } catch (Throwable $e) {
                $errors[] = 'Advance ' . ($advance->receipt_number ?: "#{$advance->id}") . ': ' . $e->getMessage();
            }
            $remaining--;
            if ($remaining <= 0) {
                break;
            }
        }

        // 2. Sync pending/errored invoices
        if ($remaining > 0) {
            $pendingInvoices = Invoice::active()->whereDate('invoice_date', '>=', $cutoff)
                ->when($endDate !== null, fn ($q) => $q->whereDate('invoice_date', '<=', $endDate))
                ->where(function ($q) {
                    $q->whereNull('zoho_invoice_id')
                        ->orWhereNotNull('zoho_sync_error')
                        ->orWhereHas('advances', fn ($aq) => $aq->whereNull('zoho_applied_at')->where(fn ($sq) => $sq->whereNull('status')->orWhere('status', '!=', 'cancelled')))
                        ->orWhere(fn ($pq) => $pq->where('payment_amount', '>', 0)->whereNull('zoho_payment_id'))
                        ->orWhere(fn ($sq) => $sq->where('split_payment_amount', '>', 0)->whereNull('zoho_split_payment_id'))
                        ->orWhereHas('payments', fn ($spq) => $spq->where('amount', '>', 0)->whereNull('zoho_payment_id'));
                })
                ->orderBy('invoice_date')
                ->limit($remaining)
                ->get();

            foreach ($pendingInvoices as $invoice) {
                try {
                    $this->syncInvoice($invoice, !empty($invoice->zoho_invoice_id));
                    $invoicesSynced++;
                } catch (Throwable $e) {
                    $errors[] = "Invoice {$invoice->invoice_number}: " . $e->getMessage();
                }
                $remaining--;
                if ($remaining <= 0) {
                    break;
                }
            }
        }

        // 3. Sync pending/errored expenses
        if ($remaining > 0) {
            $pendingExpenses = Expense::whereNull('zoho_expense_id')
                ->whereDate('date', '>=', $cutoff)
                ->when($endDate !== null, fn ($q) => $q->whereDate('date', '<=', $endDate))
                ->whereNotNull('payment_method_id')
                ->orderBy('date')
                ->limit($remaining)
                ->get();

            foreach ($pendingExpenses as $expense) {
                try {
                    $this->syncExpense($expense);
                    $expensesSynced++;
                } catch (Throwable $e) {
                    $errors[] = "Expense #{$expense->id}: " . $e->getMessage();
                }
                $remaining--;
                if ($remaining <= 0) {
                    break;
                }
            }
        }

        return [
            'advances_synced' => $advancesSynced,
            'invoices_synced' => $invoicesSynced,
            'expenses_synced' => $expensesSynced,
            'errors' => $errors,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    protected function resolvePaymentAccountAndMode(?int $aimsAccountId): array
    {
        if (!$aimsAccountId) {
            throw new RuntimeException('A payment amount was recorded without selecting a Deposit To account. Please select an account and retry Zoho sync.');
        }

        $account = Account::find($aimsAccountId);
        if (!$account) {
            throw new RuntimeException("Payment account #{$aimsAccountId} not found.");
        }

        if (empty($account->zoho_account_id)) {
            $this->attemptLazyMetadataMap();
            $account->refresh();
        }

        if (empty($account->zoho_account_id)) {
            throw new RuntimeException("AIMS account '{$account->name}' is not mapped to a Zoho Books account. Map it in Settings -> Zoho Books.");
        }

        $isCash = preg_match('/cash/i', (string) $account->name) === 1;
        $rawMode = $account->zoho_payment_mode ?: ($isCash ? 'cash' : 'upi');

        // Match Zoho Books India's exact UI payment mode labels so records don't visually fall back to Cheque.
        $mode = match (strtolower(trim((string) $rawMode))) {
            'upi' => 'UPI',
            'cash' => 'Cash',
            default => (string) $rawMode,
        };

        return [(string) $account->zoho_account_id, $mode];
    }

    protected function attemptLazyMetadataMap(?string $focus = null): void
    {
        $cachedAccounts = $this->getCachedAccounts();
        $cachedExpenseAccounts = $this->getCachedExpenseAccounts();
        $cachedTaxes = $this->getCachedTaxes();

        if ($focus === 'expense' && $cachedExpenseAccounts === []) {
            $this->fetchAndAutoMapMetadata();

            return;
        }

        if ($cachedAccounts !== [] || $cachedTaxes !== [] || $cachedExpenseAccounts !== []) {
            $this->autoMapAccounts($cachedAccounts);
            $this->autoMapExpenseCategories($cachedExpenseAccounts);
            $this->autoMapGstRates($cachedTaxes);

            return;
        }

        $this->fetchAndAutoMapMetadata();
    }

    protected function findZohoAccountByName(array $zohoAccounts, string $needle): ?array
    {
        $lower = mb_strtolower($needle);

        foreach ($zohoAccounts as $acct) {
            if (mb_strtolower((string) $acct['account_name']) === $lower) {
                return $acct;
            }
        }

        foreach ($zohoAccounts as $acct) {
            if (str_contains(mb_strtolower((string) $acct['account_name']), $lower)) {
                return $acct;
            }
        }

        return null;
    }

    protected function gstStateCode(?string $gstin): string
    {
        $trimmed = trim((string) $gstin);
        if (strlen($trimmed) >= 2) {
            $prefix = substr($trimmed, 0, 2);
            if (isset(self::GST_STATE_CODES[$prefix])) {
                return self::GST_STATE_CODES[$prefix];
            }
        }

        return 'KL';
    }

    /**
     * @return array{value: string, corrupted: bool}
     */
    private function decryptSecret(string $value): array
    {
        try {
            return [
                'value' => Crypt::decryptString($value),
                'corrupted' => false,
            ];
        } catch (Throwable) {
            if (str_starts_with(trim($value), 'eyJ')) {
                return [
                    'value' => '',
                    'corrupted' => true,
                ];
            }

            return [
                'value' => $value,
                'corrupted' => false,
            ];
        }
    }
}
