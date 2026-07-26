<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Client;
use App\Models\Room;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\GstRate;
use App\Models\Advance;
use Carbon\Carbon;

class ImportZohoBooks extends Command
{
    protected $signature = 'import:zohobooks';
    protected $description = 'Import Zoho Books data from CSV files';

    private function parseCsv($path) {
        if (!file_exists($path)) {
            $this->warn("File not found: " . basename($path));
            return [];
        }
        
        $rows = [];
        if (($handle = fopen($path, "r")) !== FALSE) {
            $headers = fgetcsv($handle);
            // clean headers
            $headers = array_map('trim', $headers);
            while (($data = fgetcsv($handle)) !== FALSE) {
                if (count($data) === count($headers)) {
                    $rows[] = array_combine($headers, $data);
                } elseif (count($data) > 0 && $data[0] !== null) {
                    // Try to pad or slice data if counts don't match (sometimes CSVs are messy)
                    $data = array_pad($data, count($headers), '');
                    $data = array_slice($data, 0, count($headers));
                    $rows[] = array_combine($headers, $data);
                }
            }
            fclose($handle);
        }
        return $rows;
    }

    public function handle()
    {
        $this->info('Starting Zoho Books import...');

        \Illuminate\Database\Eloquent\Model::unguard();

        DB::beginTransaction();
        try {
            $this->importClients(storage_path('app/imports/Contacts.csv'));
            $this->importExpenses(storage_path('app/imports/Expense.csv'));
            $this->importInvoices(storage_path('app/imports/Invoice.csv'));
            if (file_exists(storage_path('app/imports/Customer_Payment.csv'))) {
                $this->importPayments(storage_path('app/imports/Customer_Payment.csv'));
            }

            DB::commit();
            $this->info('Import completed successfully!');
        } catch (\Exception $e) {
            DB::rollBack();
            $this->error('Import failed: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
        }

        \Illuminate\Database\Eloquent\Model::reguard();
    }

    private function importClients($path)
    {
        $this->info('Importing clients...');
        $rows = $this->parseCsv($path);
        
        $count = 0;
        foreach ($rows as $row) {
            $name = $row['Display Name'] ?? $row['Contact Name'] ?? null;
            if (!$name) continue;

            $phone = $row['Phone'] ?? $row['MobilePhone'] ?? null;
            $email = $row['EmailID'] ?? null;
            $gst = $row['GST Identification Number (GSTIN)'] ?? null;
            
            // Build address
            $addressParts = array_filter([
                $row['Billing Address'] ?? '',
                $row['Billing City'] ?? '',
                $row['Billing State'] ?? '',
            ]);
            $address = implode(', ', $addressParts);

            // Check if exists
            $client = Client::where('name', $name)->first();
            if (!$client) {
                Client::create([
                    'name' => $name,
                    'phone' => $phone,
                    'email' => $email,
                    'gst_number' => $gst,
                    'address' => $address,
                ]);
                $count++;
            }
        }
        $this->info("Imported $count new clients.");
    }

    private function importExpenses($path)
    {
        $this->info('Importing expenses...');
        $rows = $this->parseCsv($path);
        
        $count = 0;
        foreach ($rows as $row) {
            $dateStr = $row['Expense Date'] ?? null;
            $amount = floatval($row['Expense Amount'] ?? 0);
            $desc = $row['Expense Description'] ?? '';
            $account = $row['Expense Account'] ?? 'Uncategorized';
            $paidThrough = $row['Paid Through'] ?? 'Cash';
            
            if (!$dateStr || $amount <= 0) continue;

            $date = Carbon::parse($dateStr)->format('Y-m-d');

            // Find or create category
            $category = ExpenseCategory::firstOrCreate(['name' => $account]);

            // Prevent duplicates (basic check)
            $exists = Expense::where('date', $date)
                ->where('amount', $amount)
                ->where('expense_category_id', $category->id)
                ->exists();

            if (!$exists) {
                Expense::create([
                    'date' => $date,
                    'expense_category_id' => $category->id,
                    'amount' => $amount,
                    'notes' => $desc,
                ]);
                $count++;
            }
        }
        $this->info("Imported $count new expenses.");
    }

    private function importInvoices($path)
    {
        $this->info('Importing invoices...');
        $rows = $this->parseCsv($path);
        
        $invoicesCount = 0;
        $itemsCount = 0;
        
        // Group by Invoice Number
        $grouped = [];
        foreach ($rows as $row) {
            $invNum = $row['Invoice Number'] ?? null;
            if ($invNum) {
                $grouped[$invNum][] = $row;
            }
        }

        // Pre-fetch GST Rates
        $gstRates = GstRate::all();
        $fallbackGst = $gstRates->first();

        // Get Rooms
        $rooms = Room::all();

        foreach ($grouped as $invNum => $items) {
            $first = $items[0];
            
            $dateStr = $first['Invoice Date'] ?? null;
            if (!$dateStr) continue;
            
            $date = Carbon::parse($dateStr)->format('Y-m-d');
            $customerName = $first['Customer Name'] ?? null;
            
            // Link client
            $client = Client::where('name', $customerName)->first();
            $clientId = $client ? $client->id : null;

            $subTotal = floatval($first['SubTotal'] ?? 0);
            $total = floatval($first['Total'] ?? 0);
            $balance = floatval($first['Balance'] ?? 0);
            
            // In Zoho, advance is likely Total - Balance
            $advance = max(0, $total - $balance);
            
            $status = ($balance <= 0) ? 'paid' : 'unpaid';
            if ($first['Invoice Status'] == 'Void') {
                $status = 'cancelled';
            }

            // Calculate total GST from items to put into Invoice total_gst and taxable_amount
            $totalGst = 0;
            $taxableAmount = 0;
            
            foreach ($items as $item) {
                $cgst = floatval($item['CGST'] ?? 0);
                $sgst = floatval($item['SGST'] ?? 0);
                $igst = floatval($item['IGST'] ?? 0);
                $itemTotalGst = $cgst + $sgst + $igst;
                $totalGst += $itemTotalGst;
                
                $itemTotal = floatval($item['Item Total'] ?? 0);
                $taxableAmount += ($itemTotal - $itemTotalGst);
            }

            // Check if invoice already exists
            $invoice = Invoice::where('invoice_number', $invNum)->first();
            
            if (!$invoice) {
                $invoice = Invoice::create([
                    'invoice_number' => $invNum,
                    'invoice_date' => $date,
                    'client_id' => $clientId,
                    'taxable_amount' => $taxableAmount,
                    'gst_amount' => $totalGst,
                    'total_amount' => $total,
                    'advance_paid' => $advance,
                    'balance_due' => $balance,
                ]);
                $invoicesCount++;

                // Import Items
                foreach ($items as $item) {
                    $itemName = $item['Item Name'] ?? '';
                    $qty = floatval($item['Quantity'] ?? 1);
                    $price = floatval($item['Item Price'] ?? 0);
                    $itemTotal = floatval($item['Item Total'] ?? 0);
                    
                    $cgstRate = floatval($item['CGST Rate %'] ?? 0);
                    $sgstRate = floatval($item['SGST Rate %'] ?? 0);
                    $totalRate = $cgstRate + $sgstRate;
                    
                    $cgstVal = floatval($item['CGST'] ?? 0);
                    $sgstVal = floatval($item['SGST'] ?? 0);
                    $igstVal = floatval($item['IGST'] ?? 0);
                    
                    // Match or Create GST Rate ID dynamically
                    $rateModel = \App\Models\GstRate::firstOrCreate(
                        ['rate_percentage' => $totalRate],
                        ['name' => 'GST ' . $totalRate . '%']
                    );
                    
                    // Match Room Number from Item Name (e.g. "Royal Chambers - Room 107")
                    $roomId = null;
                    if (preg_match('/Room\s*(\w+)/i', $itemName, $matches)) {
                        $roomNum = $matches[1];
                        $matchedRoom = $rooms->firstWhere('room_number', $roomNum);
                        if ($matchedRoom) {
                            $roomId = $matchedRoom->id;
                        }
                    }

                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'room_id' => $roomId,
                        'base_rate' => $price,
                        'nights' => $qty,
                        'amount' => $itemTotal - ($cgstVal + $sgstVal + $igstVal),
                        'discount_type' => 'fixed',
                        'discount_value' => floatval($item['Discount Amount'] ?? 0),
                        'gst_rate_id' => $rateModel->id,
                        'cgst' => $cgstVal,
                        'sgst' => $sgstVal,
                        'total' => $itemTotal,
                    ]);
                    $itemsCount++;
                }
            }
        }
        $this->info("Imported $invoicesCount invoices and $itemsCount items.");
    }

    private function importPayments($path)
    {
        $this->info('Importing payments/advances...');
        $rows = $this->parseCsv($path);
        
        $count = 0;
        foreach ($rows as $row) {
            $dateStr = $row['Date'] ?? null;
            $amount = floatval($row['Amount'] ?? 0);
            $customerName = $row['Customer Name'] ?? null;
            $desc = $row['Description'] ?? 'Zoho Import Payment';
            
            if (!$dateStr || $amount <= 0) continue;

            $date = Carbon::parse($dateStr)->format('Y-m-d');
            
            // Check if already exists
            $exists = Advance::where('date', $date)
                ->where('amount', $amount)
                ->where('customer_name', $customerName)
                ->exists();

            if (!$exists) {
                Advance::create([
                    'date' => $date,
                    'amount' => $amount,
                    'customer_name' => $customerName ?? 'Unknown',
                    'room_id' => null, // We can't easily map this from just Customer_Payment.csv
                ]);
                $count++;
            }
        }
        $this->info("Imported $count advances/payments.");
    }
}
