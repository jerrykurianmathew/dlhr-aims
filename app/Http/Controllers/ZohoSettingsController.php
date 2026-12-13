<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\GstRate;
use App\Services\ZohoBooksService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

class ZohoSettingsController extends Controller
{
    public function __construct(
        protected ZohoBooksService $zohoBooksService,
    ) {}

    public function saveSettings(Request $request)
    {
        $validated = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'organization_id' => ['required', 'string', 'max:100'],
            'dc' => ['required', 'in:in,com,eu,com.au,jp'],
            'auto_sync' => ['nullable', 'boolean'],
        ]);

        $this->zohoBooksService->saveCredentials([
            'client_id' => $validated['client_id'],
            'client_secret' => $validated['client_secret'] ?? null,
            'organization_id' => $validated['organization_id'],
            'dc' => $validated['dc'],
            'auto_sync' => $request->boolean('auto_sync'),
        ]);

        return redirect()
            ->route('settings.index', ['tab' => 'zoho'])
            ->with('settings_tab', 'zoho')
            ->with('success', 'Zoho Books settings saved.');
    }

    public function connect(Request $request)
    {
        if (!$this->zohoBooksService->hasClientCredentials()) {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => 'Please save your Zoho Client ID, Client Secret, and Organization ID first.']);
        }

        $state = Str::random(40);
        $request->session()->put('zoho_oauth_state', $state);

        return redirect()->away(
            $this->zohoBooksService->getAuthorizationUrl(route('settings.zoho.callback'), $state)
        );
    }

    public function callback(Request $request)
    {
        $expectedState = (string) $request->session()->pull('zoho_oauth_state', '');
        $actualState = (string) $request->query('state', '');

        if ($expectedState === '' || !hash_equals($expectedState, $actualState)) {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => 'Invalid Zoho OAuth state. Please try connecting again.']);
        }

        if ($request->filled('error')) {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => 'Zoho OAuth authorization denied: ' . $request->query('error')]);
        }

        $code = (string) $request->query('code', '');
        if ($code === '') {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => 'Zoho OAuth callback did not include an authorization code.']);
        }

        try {
            $this->zohoBooksService->exchangeGrantCode(
                $code,
                route('settings.zoho.callback'),
                $request->query('accounts-server'),
                $request->query('location')
            );
            $meta = $this->zohoBooksService->fetchAndAutoMapMetadata();
            $message = sprintf(
                'Connected to Zoho Books and fetched %d cash/bank accounts, %d expense/equity accounts, and %d tax rules.',
                count($meta['accounts']),
                count($meta['expense_accounts']),
                count($meta['taxes'])
            );

            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->with('success', $message);
        } catch (Throwable $e) {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => $e->getMessage()]);
        }
    }

    public function exchangeGrantToken(Request $request)
    {
        $validated = $request->validate([
            'grant_code' => ['required', 'string', 'max:512'],
        ]);

        try {
            $this->zohoBooksService->exchangeGrantCode($validated['grant_code']);
            $meta = $this->zohoBooksService->fetchAndAutoMapMetadata();

            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->with('success', sprintf(
                    'Connected to Zoho Books via Self-Client token and fetched %d cash/bank accounts, %d expense/equity accounts, and %d tax rules.',
                    count($meta['accounts']),
                    count($meta['expense_accounts']),
                    count($meta['taxes'])
                ));
        } catch (Throwable $e) {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => $e->getMessage()]);
        }
    }

    public function fetchMetadata()
    {
        if (!$this->zohoBooksService->isConfigured()) {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => 'Connect Zoho Books first before fetching accounts and taxes.']);
        }

        try {
            $meta = $this->zohoBooksService->fetchAndAutoMapMetadata();

            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->with('success', sprintf(
                    'Fetched %d Zoho cash/bank accounts, %d expense/equity accounts, and %d tax rules (auto-mapped unmapped items).',
                    count($meta['accounts']),
                    count($meta['expense_accounts']),
                    count($meta['taxes'])
                ));
        } catch (Throwable $e) {
            return redirect()
                ->route('settings.index', ['tab' => 'zoho'])
                ->with('settings_tab', 'zoho')
                ->withErrors(['zoho' => 'Failed to fetch Zoho metadata: ' . $e->getMessage()]);
        }
    }

    public function saveMappings(Request $request)
    {
        $validated = $request->validate([
            'accounts' => ['nullable', 'array'],
            'accounts.*.zoho_account_id' => ['nullable', 'string', 'max:100'],
            'accounts.*.zoho_payment_mode' => ['nullable', 'in:cash,upi,banktransfer,bankremittance,creditcard,check,others'],
            'expense_categories' => ['nullable', 'array'],
            'expense_categories.*.zoho_account_id' => ['nullable', 'string', 'max:100'],
            'gst_rates' => ['nullable', 'array'],
            'gst_rates.*.zoho_tax_id' => ['nullable', 'string', 'max:100'],
        ]);

        foreach ($validated['accounts'] ?? [] as $accountId => $mapping) {
            $account = Account::find($accountId);
            if ($account) {
                $account->update([
                    'zoho_account_id' => ($mapping['zoho_account_id'] ?? '') !== '' ? $mapping['zoho_account_id'] : null,
                    'zoho_payment_mode' => ($mapping['zoho_payment_mode'] ?? '') !== '' ? $mapping['zoho_payment_mode'] : null,
                ]);
            }
        }

        foreach ($validated['expense_categories'] ?? [] as $categoryId => $mapping) {
            $category = ExpenseCategory::find($categoryId);
            if ($category) {
                $category->update([
                    'zoho_account_id' => ($mapping['zoho_account_id'] ?? '') !== '' ? $mapping['zoho_account_id'] : null,
                ]);
            }
        }

        foreach ($validated['gst_rates'] ?? [] as $rateId => $mapping) {
            $rate = GstRate::find($rateId);
            if ($rate) {
                $rate->update([
                    'zoho_tax_id' => ($mapping['zoho_tax_id'] ?? '') !== '' ? $mapping['zoho_tax_id'] : null,
                ]);
            }
        }

        return redirect()
            ->route('settings.index', ['tab' => 'zoho'])
            ->with('settings_tab', 'zoho')
            ->with('success', 'Zoho Books account and GST mappings updated.');
    }

    public function disconnect()
    {
        $this->zohoBooksService->disconnect();

        return redirect()
            ->route('settings.index', ['tab' => 'zoho'])
            ->with('settings_tab', 'zoho')
            ->with('success', 'Disconnected from Zoho Books.');
    }
}
