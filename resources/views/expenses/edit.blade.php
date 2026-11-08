<x-app-layout>
    <x-slot name="header">
        <div style="display:flex; flex-direction:column; gap:4px; min-width:0">
            <div style="font-size:9.5px; letter-spacing:0.12em; text-transform:uppercase; color:var(--text-muted)">
                <a href="{{ route('expenses.index') }}" style="color:inherit; text-decoration:none">Expenses</a> / Edit
            </div>
            <h1 style="margin:0; font-family:'Source Serif 4',serif; font-size:25px; font-weight:600; letter-spacing:-0.015em; line-height:1.1">Edit Expense</h1>
        </div>
    </x-slot>

    @php
        $drawingCategoryIds = $categories->where('is_operational', false)->pluck('id')->map(fn($id) => (string) $id)->values()->toArray();
    @endphp
    <div style="max-width:600px" x-data="{
        selectedCategory: '{{ old('expense_category_id', $expense->expense_category_id) }}',
        drawingIds: @js($drawingCategoryIds),
        get isDrawing() {
            return this.drawingIds.includes(String(this.selectedCategory));
        }
    }">
        <form action="{{ route('expenses.update', $expense) }}" method="POST" enctype="multipart/form-data" style="display:flex; flex-direction:column; gap:24px; background:var(--bg-card); padding:32px; border:1px solid var(--border-color); border-radius:2px">
            @csrf
            @method('PUT')
            
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Date <span style="color:oklch(0.6 0.15 20)">*</span></label>
                    <input type="date" name="date" value="{{ old('date', $expense->date) }}" required style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('date') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
                
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Amount (₹) <span style="color:oklch(0.6 0.15 20)">*</span></label>
                    <input type="number" step="0.01" name="amount" value="{{ old('amount', $expense->amount) }}" required placeholder="0.00" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('amount') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:8px">
                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Category <span style="color:oklch(0.6 0.15 20)">*</span></label>
                <div style="display:flex; gap:10px">
                    <select name="expense_category_id" x-model="selectedCategory" required style="flex:1; padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        <option value="">Select category...</option>
                        @foreach($categories as $category)
                            @if((auth()->user()?->role ?? 'admin') === 'admin' || $category->is_operational)
                                <option value="{{ $category->id }}" {{ old('expense_category_id', $expense->expense_category_id) == $category->id ? 'selected' : '' }}>
                                    {{ $category->name }}{{ !$category->is_operational ? ' (Personal / Drawings)' : '' }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                </div>
                @error('expense_category_id') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Payment Method</label>
                    <select name="payment_method_id" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                        <option value="">Select payment method...</option>
                        @foreach($accounts as $account)
                            <option value="{{ $account->id }}" {{ old('payment_method_id', $expense->payment_method_id) == $account->id ? 'selected' : '' }}>
                                {{ $account->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('payment_method_id') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>

                <div style="display:flex; flex-direction:column; gap:8px">
                    <label style="font-size:12px; font-weight:500; color:var(--text-muted)">
                        Bank UTR / Reference No.
                        <span x-show="isDrawing" style="color:oklch(0.6 0.15 20)">* (Required for Drawings)</span>
                    </label>
                    <input type="text" name="utr_number" value="{{ old('utr_number', $expense->utr_number) }}" :required="isDrawing" placeholder="e.g. UTR / Cheque / Txn ID" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main)">
                    @error('utr_number') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
                </div>
            </div>

            <div style="display:flex; flex-direction:column; gap:8px">
                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Notes / Description</label>
                <textarea name="notes" rows="3" placeholder="What was this expense for?" style="padding:10px 12px; font-size:14px; border:1px solid var(--border-color); border-radius:2px; background:var(--bg-app); color:var(--text-main); font-family:inherit; resize:vertical">{{ old('notes', $expense->notes) }}</textarea>
                @error('notes') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>
            
            <div style="display:flex; flex-direction:column; gap:8px">
                <label style="font-size:12px; font-weight:500; color:var(--text-muted)">Receipt Image (Optional)</label>
                @if($expense->receipt_image)
                    <div style="margin-bottom:8px">
                        <img src="{{ Storage::url($expense->receipt_image) }}" alt="Receipt" style="max-height:100px; border-radius:2px; border:1px solid var(--border-color)">
                    </div>
                @endif
                <input type="file" name="receipt_image" accept="image/*" style="font-size:13px; color:var(--text-main)">
                @error('receipt_image') <span style="font-size:11px; color:oklch(0.6 0.15 20)">{{ $message }}</span> @enderror
            </div>

            <div style="margin-top:10px; padding-top:24px; border-top:1px solid var(--border-color); display:flex; justify-content:flex-end; gap:12px">
                <a href="{{ route('expenses.index') }}" style="padding:10px 16px; font-size:13.5px; font-weight:500; color:var(--text-muted); text-decoration:none; border:1px solid var(--border-color); border-radius:2px">Cancel</a>
                <button type="submit" style="padding:10px 24px; font-size:13.5px; font-weight:500; color:var(--bg-card); background:var(--text-main); border:none; border-radius:2px; cursor:pointer" onmouseover="this.style.background='var(--text-main-hover)'" onmouseout="this.style.background='var(--text-main)'">Update Expense</button>
            </div>
        </form>
    </div>
</x-app-layout>
