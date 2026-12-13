<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\GstRate;
use App\Models\Account;
use App\Models\EventLog;
use App\Models\ExpenseCategory;
use App\Models\Setting;
use App\Models\User;
use App\Services\ZohoBooksService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Throwable;

class SettingController extends Controller
{
    public function index(ZohoBooksService $zohoBooksService)
    {
        $gstRates = GstRate::all();
        $accounts = Account::all();
        $expenseCategories = ExpenseCategory::all();
        $users = User::orderBy('id')->get();

        $propertySettings = [
            'property_name' => Setting::get('property_name', config('app.name')),
            'property_address' => Setting::get('property_address', ''),
            'property_gst' => Setting::get('property_gst', ''),
            'property_logo' => Setting::get('property_logo', ''),
            'property_phone' => Setting::get('property_phone', ''),
            'property_email' => Setting::get('property_email', ''),
        ];

        $creds = $zohoBooksService->getCredentials();
        $zohoSettings = [
            'connected' => $zohoBooksService->isConfigured(),
            'has_client_credentials' => $zohoBooksService->hasClientCredentials(),
            'client_id' => $creds['client_id'],
            'has_client_secret' => $creds['client_secret'] !== '',
            'client_secret_preview' => $creds['client_secret'] !== ''
                ? ($zohoBooksService->maskValue($creds['client_secret']) . ' (' . strlen($creds['client_secret']) . ' chars)')
                : '',
            'secret_corrupted' => (bool) ($creds['secret_corrupted'] ?? false),
            'organization_id' => $creds['organization_id'],
            'dc' => $creds['dc'],
            'auto_sync' => Setting::get('zoho_auto_sync', '1') === '1',
            'walkin_contact_id' => Setting::get('zoho_walkin_contact_id', ''),
            'redirect_uri' => route('settings.zoho.callback'),
            'cached_accounts' => $zohoBooksService->getCachedAccounts(),
            'cached_expense_accounts' => $zohoBooksService->getCachedExpenseAccounts(),
            'cached_taxes' => $zohoBooksService->getCachedTaxes(),
        ];

        try {
            $recentZohoEvents = EventLog::where('source', 'zoho')
                ->latest('id')
                ->limit(10)
                ->get();
        } catch (Throwable) {
            $recentZohoEvents = collect();
        }

        return view('settings.index', compact('gstRates', 'accounts', 'expenseCategories', 'propertySettings', 'users', 'zohoSettings', 'recentZohoEvents'));
    }

    public function updatePropertySettings(Request $request)
    {
        $validated = $request->validate([
            'property_name' => 'required|string|max:255',
            'property_address' => 'nullable|string',
            'property_gst' => 'nullable|string|max:50',
            'property_phone' => 'nullable|string|max:50',
            'property_email' => 'nullable|email|max:255',
            'property_logo' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:5120',
        ]);

        \App\Models\Setting::set('property_name', $validated['property_name']);
        \App\Models\Setting::set('property_address', $validated['property_address'] ?? '');
        \App\Models\Setting::set('property_gst', $validated['property_gst'] ?? '');
        \App\Models\Setting::set('property_phone', $validated['property_phone'] ?? '');
        \App\Models\Setting::set('property_email', $validated['property_email'] ?? '');

        if ($request->hasFile('property_logo')) {
            $file = $request->file('property_logo');
            $filename = time() . '_' . $file->getClientOriginalName();
            $file->move(public_path('images/logos'), $filename);
            \App\Models\Setting::set('property_logo', 'images/logos/' . $filename);
        }

        return redirect()->back()->with('success', 'Property settings updated successfully.');
    }

    public function storeGstRate(Request $request)
    {
        $request->validate([
            'rate_percentage' => 'required|numeric|min:0',
        ]);

        $percentage = (float) $request->rate_percentage;
        $name = 'GST ' . $percentage . '%';

        GstRate::create([
            'name' => $name,
            'rate_percentage' => $percentage,
        ]);

        return redirect()->back()->with('success', 'GST Rate added.');
    }

    public function storeAccount(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:income,payment_method',
        ]);
        Account::create($request->all());
        return redirect()->back()->with('success', 'Account / Payment Method added.');
    }

    public function storeExpenseCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'is_operational' => 'nullable|boolean',
        ]);
        ExpenseCategory::create([
            'name' => $validated['name'],
            'is_operational' => $request->boolean('is_operational', true),
        ]);
        return redirect()->back()->with('success', 'Expense Category added.');
    }

    public function updateExpenseCategory(Request $request, ExpenseCategory $category)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'is_operational' => 'required|boolean',
        ]);
        $category->update([
            'name' => $validated['name'],
            'is_operational' => $request->boolean('is_operational'),
        ]);
        return redirect()->back()->with('success', 'Expense Category updated.');
    }

    public function destroyGstRate(GstRate $gstRate)
    {
        try {
            $gstRate->delete();
            return redirect()->back()->with('success', 'GST Rate deleted.');
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == '23000') {
                return redirect()->back()->with('error', 'Cannot delete this GST Rate because it is currently in use.');
            }
            return redirect()->back()->with('error', 'An error occurred while deleting the GST Rate.');
        }
    }

    public function destroyAccount(Account $account)
    {
        try {
            $account->delete();
            return redirect()->back()->with('success', 'Account deleted.');
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == '23000') {
                return redirect()->back()->with('error', 'Cannot delete this account because it is currently in use.');
            }
            return redirect()->back()->with('error', 'An error occurred while deleting the account.');
        }
    }

    public function destroyExpenseCategory(ExpenseCategory $category)
    {
        try {
            $category->delete();
            return redirect()->back()->with('success', 'Expense Category deleted.');
        } catch (\Illuminate\Database\QueryException $e) {
            if ($e->getCode() == '23000') {
                return redirect()->back()->with('error', 'Cannot delete this expense category because it is currently in use.');
            }
            return redirect()->back()->with('error', 'An error occurred while deleting the expense category.');
        }
    }

    public function updateProfile(Request $request)
    {
        $user = Auth::user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$user->id,
            'password' => 'nullable|min:8|confirmed',
        ]);

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        return redirect()->back()->with('success', 'Profile updated successfully.');
    }

    public function storeUser(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8',
            'role' => 'required|in:admin,manager,ca',
        ]);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
        ]);

        return redirect()->back()->with('success', 'User account created successfully.');
    }

    public function updateUser(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,' . $user->id,
            'role' => 'required|in:admin,manager,ca',
            'password' => 'nullable|string|min:8',
        ]);

        // Prevent demoting the last admin or oneself accidentally
        if ($user->id === Auth::id() && $validated['role'] !== 'admin') {
            return redirect()->back()->withErrors(['role' => 'You cannot remove Admin role from your own active account.']);
        }

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->role = $validated['role'];
        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        return redirect()->back()->with('success', 'User account updated successfully.');
    }

    public function destroyUser(User $user)
    {
        if ($user->id === Auth::id()) {
            return redirect()->back()->withErrors(['user' => 'You cannot delete your own currently logged-in account.']);
        }

        $user->delete();
        return redirect()->back()->with('success', 'User account deleted.');
    }
}
