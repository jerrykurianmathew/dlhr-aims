<?php

namespace App\Http\Controllers;

use App\Models\ExpenseCategory;
use App\Models\GstRate;
use App\Models\Account;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        $categories = ExpenseCategory::all();
        $gstRates = GstRate::all();
        $accounts = Account::all();
        return view('settings.index', compact('categories', 'gstRates', 'accounts'));
    }

    public function reports()
    {
        return view('reports.index');
    }
}
